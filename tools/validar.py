#!/usr/bin/env python3
"""Valida resultados.json antes de publicarlo y lo reescribe con un sorteo por línea.

Uso:  python3 tools/validar.py [resultados.json]
Sale con error (y no toca el archivo) si encuentra un problema.
"""
import json, sys, datetime


def validar(d):
    errs, ids = [], set()
    for k in ('actualizado', 'hora'):
        if k not in d.get('meta', {}): errs.append('meta.%s falta' % k)
    if d.get('meta', {}).get('muestra'): errs.append('meta.muestra debe ser false en datos reales')
    for l in d['loterias']:
        ids.add(l['id'])
        if l.get('dia') is None and 'prox' not in l: errs.append('%s: sin día ni prox' % l['id'])
        if l.get('prox'): datetime.date.fromisoformat(l['prox'])
    vistos = set()
    for s in d['sorteos']:
        datetime.date.fromisoformat(s['f'])
        k = (s['l'], s['f'])
        if k in vistos: errs.append('sorteo duplicado %s' % (k,))
        vistos.add(k)
        if s['l'] not in ids: errs.append('sorteo de lotería desconocida %s' % s['l'])
        if len(s['n']) != 4 or not s['n'].isdigit(): errs.append('%s %s: número inválido' % k)
        if len(s['s']) != 3 or not s['s'].isdigit(): errs.append('%s %s: serie inválida' % k)
        if len(s.get('src', [])) < 2 and not any('imagen entregada por el editor' in f for f in s.get('src', [])): errs.append('%s %s: menos de 2 fuentes' % k)
        for c in s.get('secos', []):
            if len(c['n']) != 4 or not c['n'].isdigit(): errs.append('%s %s: seco con número inválido %s' % (k + (c['n'],)))
            if not c.get('ss') and (len(c.get('s', '')) != 3 or not c['s'].isdigit()): errs.append('%s %s: seco %s con serie inválida' % (k + (c['n'],)))
            if not c.get('v') and not c.get('nom'): errs.append('%s %s: seco %s sin valor ni nombre' % (k + (c['n'],)))
        if 'secos' not in s and not s.get('pend'): errs.append('%s %s: sin secos ni pend' % k)
    hoy = datetime.date.today() + datetime.timedelta(days=1)
    for s in d['sorteos']:
        if datetime.date.fromisoformat(s['f']) > hoy: errs.append('%s %s: fecha en el futuro' % (s['l'], s['f']))
    return errs


def escribir(d, path):
    j = lambda x: json.dumps(x, ensure_ascii=False, separators=(',', ':'))
    d['sorteos'].sort(key=lambda s: (s['f'], s['l']), reverse=True)
    out = ('{\n"meta":' + j(d['meta']) + ',\n"loterias":[\n' + ',\n'.join(j(l) for l in d['loterias']) +
           '\n],\n"sorteos":[\n' + ',\n'.join(j(s) for s in d['sorteos']) + '\n]\n}\n')
    json.loads(out)
    open(path, 'w', encoding='utf-8').write(out)


if __name__ == '__main__':
    path = sys.argv[1] if len(sys.argv) > 1 else 'resultados.json'
    d = json.load(open(path, encoding='utf-8'))
    errs = validar(d)
    if errs: sys.exit('NO PUBLICAR. Errores:\n  ' + '\n  '.join(errs))
    escribir(d, path)
    n = {}
    for s in d['sorteos']: n[s['l']] = n.get(s['l'], 0) + 1
    print('OK · %d loterías · %d sorteos · %d secos · actualizado %s %s' % (
        len(d['loterias']), len(d['sorteos']), sum(len(s.get('secos', [])) for s in d['sorteos']),
        d['meta']['actualizado'], d['meta']['hora']))
