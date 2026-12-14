#!/usr/bin/env python3
"""Fail if any translatable string of the plugin is missing from a bundled translation.

Extracts every string WordPress would translate (PHP and block-editor JS via xgettext, the
plugin header Description, block.json titles/descriptions/keywords), then checks each
languages/*.po: every string present, translated and not fuzzy; the .mo compiled from that
.po; and the block-editor JSON catalogues up to date.

Needs: xgettext (gettext) and polib. Run from anywhere: python3 .github/scripts/check-translations.py
"""
import glob
import hashlib
import json
import os
import re
import subprocess
import sys
import tempfile

import polib

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
DOMAIN = 'schedule-for-libretime'
PHP_KEYWORDS = ['__', '_e', 'esc_html__', 'esc_html_e', 'esc_attr__', 'esc_attr_e', '_x:1,2c', '_ex:1,2c', '_n:1,2', 'esc_html_x:1,2c', 'esc_attr_x:1,2c']
JS_KEYWORDS = ['__', '_x:1,2c', '_n:1,2']


def rel(path):
    return os.path.relpath(path, ROOT).replace(os.sep, '/')


def xgettext(files, lang, keywords):
    if not files:
        return []
    with tempfile.NamedTemporaryFile(suffix='.pot', delete=False) as tmp:
        out = tmp.name
    cmd = ['xgettext', '--from-code=UTF-8', '-L', lang, '--no-wrap', '-o', out] + ['--keyword=' + k for k in keywords] + files
    subprocess.run(cmd, check=True, cwd=ROOT)
    entries = [(e.msgctxt, e.msgid, [o[0] for o in e.occurrences]) for e in polib.pofile(out) if e.msgid] if os.path.getsize(out) else []
    os.unlink(out)
    return entries


def source_strings():
    """(context, msgid) -> list of source files."""
    php = sorted(rel(p) for p in glob.glob(os.path.join(ROOT, '**', '*.php'), recursive=True) if '/.git/' not in p and '/vendor/' not in p)
    js = sorted(rel(p) for p in glob.glob(os.path.join(ROOT, 'blocks', '*', 'index.js')))
    strings = {}
    for ctx, msgid, refs in xgettext(php, 'PHP', PHP_KEYWORDS) + xgettext(js, 'JavaScript', JS_KEYWORDS):
        strings.setdefault((ctx, msgid), []).extend(refs)
    # Plugin header: WordPress translates the Description shown on the Plugins screen.
    main = open(os.path.join(ROOT, DOMAIN + '.php'), encoding='utf-8').read()
    m = re.search(r'^\s*\*\s*Description:\s*(.+?)\s*$', main, re.M)
    if m:
        strings.setdefault((None, m.group(1)), []).append(DOMAIN + '.php (header)')
    # block.json: title, description and keywords, with the contexts WordPress uses.
    for path in glob.glob(os.path.join(ROOT, 'blocks', '*', 'block.json')):
        data = json.load(open(path, encoding='utf-8'))
        if data.get('title'):
            strings.setdefault(('block title', data['title']), []).append(rel(path))
        if data.get('description'):
            strings.setdefault(('block description', data['description']), []).append(rel(path))
        for kw in data.get('keywords', []):
            strings.setdefault(('block keyword', kw), []).append(rel(path))
    return strings


def main():
    strings = source_strings()
    js_files = {rel(p) for p in glob.glob(os.path.join(ROOT, 'blocks', '*', 'index.js'))}
    problems = []
    pos = sorted(glob.glob(os.path.join(ROOT, 'languages', DOMAIN + '-*.po')))
    if not pos:
        problems.append('no languages/*.po files found')
    for po_path in pos:
        locale = os.path.basename(po_path)[len(DOMAIN) + 1:-3]
        po = polib.pofile(po_path)
        translated = {(e.msgctxt, e.msgid): e.msgstr for e in po if e.msgstr and 'fuzzy' not in e.flags}
        missing = [(k, v) for k, v in strings.items() if k not in translated]
        for (ctx, msgid), refs in missing:
            problems.append('%s: missing translation for %s"%s" (%s)' % (locale, ('[%s] ' % ctx) if ctx else '', msgid, ', '.join(sorted(set(refs)))))
        # The compiled .mo must match the .po.
        mo_path = po_path[:-3] + '.mo'
        if not os.path.exists(mo_path):
            problems.append('%s: %s is missing (compile the .po)' % (locale, rel(mo_path)))
        else:
            mo = {(e.msgctxt, e.msgid): e.msgstr for e in polib.mofile(mo_path) if e.msgid}
            stale = [k for k, v in translated.items() if mo.get(k) != v]
            if stale:
                problems.append('%s: %s is out of date with the .po (%d strings differ, e.g. "%s") - recompile it' % (locale, rel(mo_path), len(stale), stale[0][1][:60]))
        # Block-editor JSON catalogues: one per script, named after the md5 of its path.
        for js in sorted(js_files):
            json_path = os.path.join(ROOT, 'languages', '%s-%s-%s.json' % (DOMAIN, locale, hashlib.md5(js.encode()).hexdigest()))
            needed = {k: translated.get(k) for k, refs in strings.items() if js in refs}
            if not os.path.exists(json_path):
                problems.append('%s: %s is missing (editor strings of %s)' % (locale, rel(json_path), js))
                continue
            messages = json.load(open(json_path, encoding='utf-8'))['locale_data']['messages']
            for (ctx, msgid), value in needed.items():
                key = (ctx + '\u0004' + msgid) if ctx else msgid
                if value and messages.get(key, [None])[0] != value:
                    problems.append('%s: %s lacks or has an outdated "%s"' % (locale, rel(json_path), msgid[:60]))
    if problems:
        print('Translation check FAILED:\n  - ' + '\n  - '.join(problems))
        return 1
    print('Translation check passed: %d strings, all translated in %s.' % (len(strings), ', '.join(os.path.basename(p)[len(DOMAIN) + 1:-3] for p in pos)))
    return 0


if __name__ == '__main__':
    sys.exit(main())
