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
2. Los secos se toman de la lista oficial (en texto, o en la imagen oficial de Facebook leída como dice la sección "Facebook oficial") o de un agregador cuya cantidad coincida con el plan de premios. Si no cuadra, el sorteo va con `pend: 1` y sin `secos`. Las tareas en la nube no pueden leer Facebook ni imágenes: para ellas, una lista que solo está en imagen sigue siendo `pend: 1`.
3. Hay medios que confunden el mayor con un seco o un bono (por ejemplo, La Razón de México). Nunca usar una sola fuente.
4. El valor del premio mayor (`m`) se omite si las fuentes no coinciden.
5. Festivos: cada lotería mueve su sorteo a su manera, a veces antes y a veces después. Hay que poner `prox` con la fecha real y quitarlo cuando ya se jugó.
6. Se guardan como máximo los últimos 4 sorteos de cada lotería.
7. Antes de cada commit: `python3 tools/validar.py resultados.json`. Si falla, no se publica.

## Actualizar la página y la nota (obligatorio)
Orden del editor (24 dic 2026): cada vez que se publiquen datos nuevos, y cada vez que el editor entregue los números o la imagen de un sorteo, deben quedar actualizados los dos enlaces sin que él lo pida: https://pluralidadz.com/loteria/ y la nota "Resultados de las loterías del [fecha]". Los dos salen de `resultados.json`.
1. Publicar `resultados.json` (commit, push y comprobación).
2. Abrir con la herramienta de lectura web https://pluralidadz.com/wp-json/pzl/v1/ping . Es el aviso público del complemento `pz-loterias`: el sitio vuelve a leer el archivo y reescribe la nota. No es editar WordPress y está autorizado.
3. La respuesta trae `datos` (fecha y hora). Debe coincidir con `meta.actualizado` y `meta.hora`. Si trae una anterior o es una copia guardada, esperar 5 minutos (caché de GitHub) y repetir. Si no se logra, decirlo en el informe: el sitio se pone al día solo en unos 10 a 15 minutos.

Lo que entregue el editor se carga de una vez. Orden del editor (25 dic 2026): las imágenes que él envía ya las verificó, así que valen sin esperar una segunda fuente (excepción a la regla 1). Con su imagen basta una fuente: en `src` se anota "imagen entregada por el editor" y el validador la acepta. Se transcriben dos veces y se comparan, para no copiar mal; si una cifra no se lee con seguridad, se le pregunta. Los números que dé sin imagen siguen las reglas de siempre. Si algo no cumple, se le dice qué falta.

## Fuentes en texto
- Oficiales (miralas primero: suelen publicar la lista completa en texto la misma noche):
  - Meta: loteriadelmeta.gov.co/resultados (y el acta en PDF del sorteo en loteriadelmeta.gov.co/wp-content/uploads/).
  - Bogotá: loteriadebogota.com/resultados-sorteo/NÚMERO (la página /resultados necesita JavaScript); también bogota.gov.co.
  - Huila: loteriadelhuila.com (una página por sorteo y "resultado del último sorteo").
  - Cundinamarca: venta.loteriadecundinamarca.com.co/results y las actas en loteriadecundinamarca.com.co.
  - Manizales: loteriademanizales.com y /resultados-anteriores.
  - Cauca: loteriadelcauca.gov.co/la-loteria/ultimos-resultados.
  - Risaralda: loteriadelrisaralda.com/resultados. Extra: extradecolombia.com.co.
- Listas completas de secos: resultadodelaloteria.com, resultadodelchance.com, loteriasdehoy.com, loteriasdehoy.co, nacionalloteria.com, mundonets.com.
- Para confirmar el mayor: El Tiempo, Minuto30, Noticias Caracol, Claro Sports, Blu Radio, Vanguardia, colombia.com.

## Facebook oficial (tarea "Loterías: Facebook oficial", Chrome del iMac)
Las loterías publican sus resultados completos (mayor, serie y todos los secos) en una imagen en su página oficial de Facebook, por lo general entre 20 minutos y 3 horas después del sorteo y varias horas antes que los agregadores en texto. Esa imagen es la fuente oficial. La lee solo la tarea que usa el Chrome del iMac, donde Facebook tiene la sesión iniciada.
- Las páginas están en `facebook.json` (id de la lotería → `url` de la página y `conf`, cómo se confirmó). Las 15 quedaron confirmadas el 20 dic 2026. Solo vale la página oficial de la lotería: nombre exacto, insignia de verificación o enlace desde el sitio oficial de la lotería. Nunca páginas de fans, vendedores, chances ni medios. Si falta una página, la tarea la busca, la confirma así y la agrega.
- La publicación debe decir el número de sorteo y la fecha, y deben coincidir con el sorteo que se busca.
- Lectura: captura la imagen con zoom por partes (mayor y premios grandes, luego cada bloque de secos), transcribe dos veces por separado y compara las dos lecturas con Python. Solo se carga si coinciden exactamente y si la cantidad de secos cuadra con el último sorteo cargado de esa lotería (o con el plan de premios que diga la imagen). Si hay una sola cifra dudosa, el sorteo queda con `pend: 1`.
- Valores: el que dice cada fila de la imagen, en pesos brutos. Bonos y premios en especie van con `nom` y sin `v`.
- En `src` se anota `facebook.com/<página>` además de las otras fuentes.
- Mayor y serie: la imagen oficial cuenta como fuente oficial, pero sigue haciendo falta una segunda fuente que coincida (regla 1).
- Si luego aparece la lista en texto en un agregador, la siguiente tarea la compara con la cargada. Si alguna cifra no coincide, gana la oficial; si la duda es sobre la lectura de la imagen, se vuelve a `pend: 1` y se avisa.
