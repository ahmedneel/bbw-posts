#!/usr/bin/env python3
"""Photo helper for buildbetterwebsite.com post rewrites.

The site's own photo fetch (Openverse / Wikimedia from the shared host) is often
rate-limited, so posts are published with photos already embedded instead of
<!--bbw-img:...--> placeholders. Photos are free (CC0, public domain or CC BY,
never share-alike/NC/ND) files from Wikimedia Commons, stored in images/ of this
repo and served through jsDelivr pinned to a commit.

Commands (run from the repo root):
  python3 tools/photos.py shortlist "web designer laptop" [-n 20]
      Candidate Commons file titles from tools/photo_index.json, best first,
      skipping photos already used (tools/used.json).
  python3 tools/photos.py fetch 51-1 "Title_prefix_1" ["Title_prefix_2" ...]
      Checks the first candidate that passes (license, size), downloads it,
      crops portrait shots to 3:2, saves images/51-1.jpg, records it in
      tools/used.json. Slow on purpose (Wikimedia rate limits).
  python3 tools/photos.py embed /path/item.json
      Replaces the placeholders in every language of the item with <figure>
      HTML (image key <en_id>-<n>, in placeholder order). Uses the commit that
      HEAD points to, so commit and push images/ + tools/used.json FIRST.
"""
import hashlib, html, io, json, os, re, subprocess, sys, time, urllib.parse

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
UA = "BBWImageBot/1.0 (https://buildbetterwebsite.com)"
INDEX = os.path.join(ROOT, 'tools', 'photo_index.json')
USED = os.path.join(ROOT, 'tools', 'used.json')
IMG = os.path.join(ROOT, 'images')
REPO = 'ahmedneel/bbw-posts'

CREDIT = {
    'en': ('Photo by', 'via Wikimedia Commons'),
    'bn': ('ছবি:', 'Wikimedia Commons থেকে'),
    'es': ('Foto de', 'vía Wikimedia Commons'),
    'fr': ('Photo de', 'via Wikimedia Commons'),
    'de': ('Foto von', 'über Wikimedia Commons'),
}
SYN = {
    'person': ['person', 'man', 'woman', 'people', 'girl', 'guy', 'businessman', 'businesswoman', 'hands'],
    'woman': ['woman', 'girl', 'businesswoman'],
    'laptop': ['laptop', 'macbook', 'notebook', 'computer'],
    'computer': ['computer', 'laptop', 'macbook', 'desktop', 'imac', 'monitor'],
    'smartphone': ['smartphone', 'phone', 'iphone', 'mobile', 'cellphone'],
    'phone': ['smartphone', 'phone', 'iphone', 'mobile'],
    'code': ['code', 'coding', 'programming', 'programmer', 'developer', 'css', 'html'],
    'developer': ['developer', 'programmer', 'coding', 'code'],
    'team': ['team', 'meeting', 'colleagues', 'coworking', 'people', 'discussing', 'networking'],
    'meeting': ['meeting', 'team', 'discussing', 'conference'],
    'office': ['office', 'workspace', 'desk', 'coworking'],
    'server': ['server', 'servers', 'datacenter', 'rack', 'racks'],
    'analytics': ['analytics', 'chart', 'charts', 'graph', 'statistics', 'dashboard', 'data'],
    'notes': ['notes', 'notebook', 'notepad', 'planner', 'writing'],
    'shopping': ['shopping', 'shop', 'store', 'credit', 'card'],
    'payment': ['payment', 'credit', 'card'],
    'security': ['security', 'lock', 'padlock', 'password'],
    'designer': ['designer', 'design', 'sketching', 'wireframes', 'wacom', 'workspace'],
    'web': ['web', 'website', 'coding', 'code', 'designer', 'developer'],
    'website': ['website', 'web', 'browsing', 'coding'],
    'working': ['working', 'work', 'works', 'typing', 'workspace'],
    'desk': ['desk', 'table', 'workspace', 'desktop'],
    'writing': ['writing', 'notes', 'notebook', 'pen'],
    'planning': ['planning', 'planner', 'notes', 'calendar', 'brainstorming', 'strategy'],
    'customer': ['customer', 'shopper', 'woman', 'man', 'client'],
    'business': ['business', 'businessman', 'businesswoman', 'office', 'networking'],
    'typing': ['typing', 'keyboard', 'hands'],
    'reading': ['reading', 'reads', 'browsing', 'looking'],
    'scrolling': ['browsing', 'looking', 'checking', 'phone'],
}
SA = re.compile(r'\bSA\b|\bNC\b|\bND\b|SHARE', re.I)


def curl(url, binary=False, tries=4):
    for a in range(tries):
        r = subprocess.run(['curl', '-s', '-m', '60', '-A', UA, '-w', '\n%{http_code}', url], capture_output=True)
        body, code = r.stdout.rsplit(b'\n', 1)
        if code == b'200':
            return body if binary else body.decode('utf-8', 'replace')
        print('  http', code.decode(), url[-70:], file=sys.stderr)
        time.sleep(30 * (a + 1))
    return None


def load(p, d):
    return json.load(open(p)) if os.path.exists(p) else d


def tok(t):
    t = t.lower()[5:]
    t = re.sub(r'\(unsplash[^)]*\)', ' ', t)
    return set(re.findall(r'[a-z]+', t))


def shortlist(q, n=20):
    idx = load(INDEX, {})
    used = {v['title'] for v in load(USED, {}).values()}
    words = [w for w in q.lower().split() if w not in ('on', 'with', 'of', 'a', 'small')]
    res = []
    for cat, titles in idx.items():
        for t in titles:
            if t in used or not re.search(r'\.jpe?g$', t, re.I):
                continue
            tw = tok(t)
            sc = 0
            for w in words:
                syn = set(SYN.get(w, [])) | {w}
                if tw & syn:
                    sc += 1 if w in tw else 0.6
            if cat == 'Images_from_Unsplash':
                sc += 0.3
            if sc >= 1.2:
                res.append((sc, t, cat))
    res.sort(key=lambda x: (-x[0], x[1]))
    seen = set()
    for sc, t, cat in res:
        if t in seen:
            continue
        seen.add(t)
        print(f'{sc:.1f}  {t[5:]}  [{cat}]')
        if len(seen) >= n:
            break


def info(title):
    from bs4 import BeautifulSoup
    h = curl('https://commons.wikimedia.org/wiki/' + urllib.parse.quote(title))
    if not h:
        return None
    s = BeautifulSoup(h, 'html.parser')
    lic = [x.get_text(strip=True) for x in s.select('.licensetpl_short')]
    author = ''
    aut = s.find(id='fileinfotpl_aut')
    if aut and aut.find_next_sibling('td'):
        author = aut.find_next_sibling('td').get_text(' ', strip=True)
    m = re.search(r'\(([\d,]+) × ([\d,]+) pixels', h)
    o = re.search(r'https://upload\.wikimedia\.org/wikipedia/commons/([0-9a-f]/[0-9a-f]{2})/([^"?]+)', h)
    if not m or not o:
        return None
    lic_ok = None
    for l in lic:
        L = l.upper().replace('-', ' ')
        if SA.search(L):
            continue
        if 'CC0' in L:
            lic_ok = 'CC0'; break
        if 'PUBLIC DOMAIN' in L or L.startswith('PD'):
            lic_ok = 'Public domain'; break
        mm = re.match(r'CC BY (\d\.\d)', L)
        if mm:
            lic_ok = 'CC BY ' + mm.group(1); break
    return dict(title=title, lic=lic, license=lic_ok, author=clean_author(author),
                w=int(m.group(1).replace(',', '')), h=int(m.group(2).replace(',', '')),
                path=o.group(1), fn=o.group(2))


def clean_author(a):
    a = re.sub(r'\s+', ' ', a).strip()
    parts = a.split(' ')
    # Unsplash uploads list "Real Name username": drop the trailing username
    if len(parts) >= 2 and re.fullmatch(r'[a-z0-9_.]+', parts[-1]) and not re.search(r'\b(from|of)\b', a):
        a = ' '.join(parts[:-1])
    return a[:80] or 'Unknown author'


def resolve(prefix):
    idx = load(INDEX, {})
    prefix = prefix.replace(' ', '_')
    if prefix.startswith('File:'):
        prefix = prefix[5:]
    for titles in idx.values():
        for t in titles:
            if t[5:].startswith(prefix):
                return t
    return 'File:' + prefix


def fetch(key, prefixes):
    from PIL import Image, ImageOps
    used = load(USED, {})
    taken = {v['title'] for k, v in used.items() if k != key}
    os.makedirs(IMG, exist_ok=True)
    for p in prefixes:
        t = resolve(p)
        if t in taken:
            print('already used:', t); continue
        inf = info(t)
        if not inf:
            print('no info:', t); continue
        if not inf['license']:
            print('license not allowed:', t, inf['lic']); continue
        if max(inf['w'], inf['h']) < 1000 or min(inf['w'], inf['h']) < 600:
            print('too small:', t, inf['w'], inf['h']); continue
        base = 'https://upload.wikimedia.org/wikipedia/commons/'
        urls = []
        if max(inf['w'], inf['h']) > 1280:
            px = 1280 if inf['w'] >= inf['h'] else 960
            urls.append(f"{base}thumb/{inf['path']}/{inf['fn']}/{px}px-{inf['fn']}")
        urls.append(base + inf['path'] + '/' + inf['fn'])
        data = None
        for u in urls:
            data = curl(u, binary=True)
            if data and len(data) > 5000:
                break
        if not data:
            print('download failed:', t); continue
        im = ImageOps.exif_transpose(Image.open(io.BytesIO(data))).convert('RGB')
        W, H = im.size
        if H > W / 1.4:
            nh = int(W / 1.5); top = int((H - nh) * 0.4)
            im = im.crop((0, top, W, top + nh))
        if im.size[0] > 1200:
            im = im.resize((1200, int(im.size[1] * 1200 / im.size[0])), Image.LANCZOS)
        im.save(os.path.join(IMG, key + '.jpg'), 'JPEG', quality=80, optimize=True, progressive=True)
        inf['out_w'], inf['out_h'] = im.size
        inf.pop('lic', None)
        used[key] = inf
        json.dump(used, open(USED, 'w'), indent=1, ensure_ascii=False)
        print('OK', key, t, inf['license'], inf['author'])
        return True
    print('NONE for', key)
    return False


def figure(key, caption, lang, sha, meta):
    by, via = CREDIT.get(lang, CREDIT['en'])
    src = f'https://cdn.jsdelivr.net/gh/{REPO}@{sha}/images/{key}.jpg'
    page = 'https://commons.wikimedia.org/wiki/' + urllib.parse.quote(meta['title'], safe=':/')
    cap = html.escape(caption, quote=False)
    alt = html.escape(caption, quote=True)
    who = html.escape(meta['author'], quote=False)
    return (f'<figure class="wp-block-image size-large"><img decoding="async" loading="lazy" src="{src}" '
            f'alt="{alt}" width="{meta["out_w"]}" height="{meta["out_h"]}"/>'
            f'<figcaption>{cap} <a href="{page}" target="_blank" rel="noopener nofollow">'
            f'{by} {who} ({meta["license"]})</a>, {via}.</figcaption></figure>')


def embed(path):
    item = json.load(open(path))
    used = load(USED, {})
    sha = subprocess.run(['git', '-C', ROOT, 'rev-parse', 'HEAD'], capture_output=True, text=True).stdout.strip()
    eid = item['en_id']
    for lang in ('en', 'bn', 'es', 'fr', 'de'):
        c = item[lang]['content']
        n = [0]
        def rep(m):
            n[0] += 1
            key = f'{eid}-{n[0]}'
            if key not in used:
                raise SystemExit(f'missing photo {key}: run fetch first')
            return figure(key, m.group(2).strip(), lang, sha, used[key])
        item[lang]['content'] = re.sub(r'<!--bbw-img:([^|]*)\|(.*?)-->', rep, c)
    json.dump(item, open(path, 'w'), ensure_ascii=False, indent=1)
    print('embedded with', sha[:10])


if __name__ == '__main__':
    a = sys.argv[1:]
    if not a:
        print(__doc__); sys.exit(0)
    if a[0] == 'shortlist':
        n = 20
        if '-n' in a:
            n = int(a[a.index('-n') + 1])
        shortlist(a[1], n)
    elif a[0] == 'fetch':
        sys.exit(0 if fetch(a[1], a[2:]) else 1)
    elif a[0] == 'embed':
        embed(a[1])
    else:
        print(__doc__)
