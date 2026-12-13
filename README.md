# Resultados de loterías de Colombia · datos de pluralidadz.com

`resultados.json` alimenta la página de resultados de loterías de pluralidadz.com. La página lo descarga desde
`https://raw.githubusercontent.com/pluralidadz/loteria/main/resultados.json`; si no puede, usa la copia que trae incrustada.

Los resultados son informativos. Antes de reclamar un premio hay que verificarlo con la lotería.

## Formato
- `meta`: `actualizado` (AAAA-MM-DD), `hora` (HH:MM, hora de Colombia), `muestra` (siempre `false`).
- `loterias[]`: `id`, `n` nombre, `dia` (0 = lunes … 5 = sábado; `null` para el Extra de Colombia), `hora` "HH:MM", `hc` (hora confirmada), `prox` opcional: fecha del próximo sorteo cuando un festivo lo mueve de su día normal (`null` si no se conoce).
- `sorteos[]` (un sorteo por línea, el más reciente primero): `l` id de la lotería, `f` fecha en que se jugó, `sorteo` número, `n` 4 cifras, `s` serie de 3 cifras, `m` premio mayor bruto (solo si las fuentes coinciden), `src` fuentes, `nota` opcional, y `secos[]` o `pend: 1` si los secos todavía no están confirmados.
- `secos[]`: `n`, `s`, `v` valor bruto en pesos, `nom` opcional (bonos, "Mayor invertido", "Gana siempre"), `ss: 1` si el premio vale con cualquier serie.

## Reglas para publicar
1. El número mayor y su serie se publican solo si coinciden en **dos fuentes**, una oficial cuando exista. Si no hay dos fuentes que coincidan, no se agrega el sorteo y la página lo muestra como "esperando resultado".
2. Los secos se toman de la lista oficial o de un agregador cuya cantidad coincida con el plan de premios. Si no cuadra o solo está en imagen, el sorteo va con `pend: 1` y sin `secos`.
3. Hay medios que confunden el mayor con un seco o un bono (por ejemplo, La Razón de México). Nunca usar una sola fuente.
4. El valor del premio mayor (`m`) se omite si las fuentes no coinciden.
5. Festivos: cada lotería mueve su sorteo a su manera, a veces antes y a veces después. Hay que poner `prox` con la fecha real y quitarlo cuando ya se jugó.
6. Se guardan como máximo los últimos 4 sorteos de cada lotería.
7. Antes de cada commit: `python3 tools/validar.py resultados.json`. Si falla, no se publica.

## Fuentes en texto
- Oficiales: bogota.gov.co (Lotería de Bogotá), loteriadelhuila.com, loteriadelrisaralda.com/resultados, extradecolombia.com.co.
- Listas completas de secos: resultadodelaloteria.com, resultadodelchance.com, loteriasdehoy.com, loteriasdehoy.co, nacionalloteria.com, mundonets.com.
- Para confirmar el mayor: El Tiempo, Minuto30, Noticias Caracol, Claro Sports, Blu Radio, Vanguardia, colombia.com.
