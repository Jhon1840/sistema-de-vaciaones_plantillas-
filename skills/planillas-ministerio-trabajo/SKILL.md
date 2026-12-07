---
name: planillas-ministerio-trabajo
description: Analiza, reproduce o valida las hojas mensual y de aguinaldo del Ministerio de Trabajo a partir de PLANILLA SALARIAL en recursos Excel del repositorio. Incluye el origen de los campos, las fórmulas observadas y las diferencias entre las plantillas.
---

# Planillas del Ministerio de Trabajo

Usa `resources/excel/formatos.xlsx` como referencia privada. Esta guía describe la estructura y las fórmulas del libro. Para documentar o probar cambios, conserva solo encabezados, referencias de celda, reglas y datos sintéticos. Mantén los libros con registros reales fuera de Git.

## Origen de los datos

La referencia interna es `PLANILLA SALARIAL`. En la copia inspeccionada, la fila 1 contiene encabezados y las filas 2 a 67 contienen registros. Las dos hojas del Ministerio conservan la secuencia y los campos de documento de esos registros. El cruce se verificó en las 66 filas. Usa el tipo y número de documento para comprobar correspondencias y detectar duplicados. `A` es el correlativo y `B` está rotulado `Codigo de Empleador`.

- **Datos de identificación, laborales e importes base.** En `PLANILLA SALARIAL` están guardados como valores. El libro permite verificar su contenido y correspondencia, pero no demuestra cómo se cargaron originalmente.
- **Bono de antigüedad.** `PLANILLA SALARIAL!AD2:AD67` enlaza con `CALCULO BONO DE ANTIGUEDAD!M2:M67` en la misma fila. La hoja auxiliar guarda valores y fórmulas del tipo `=J2*K2*L2`. `J` es sueldo mínimo nacional, `K` el factor de cálculo y `L` el porcentaje. Se verificó el cruce por documento con la hoja auxiliar.
- **RC-IVA.** `PLANILLA SALARIAL!AR` contiene importes guardados y cuatro referencias directas a `RC-IVA!X`, la columna de impuesto retenido a pagar. Las referencias apuntan a filas específicas de la hoja auxiliar. Resuelve el vínculo o toma el importe de la planilla original según el alcance de la exportación. Evita inferir una relación por número de fila entre esas dos hojas.
- **Planillas operativas externas.** El libro no enlaza las dos hojas del Ministerio con los Excel operativos de septiembre, octubre ni con `planilla de sueldos CON FORMULA.xlsx`. Las comparaciones por número de documento con esos tres archivos no establecieron correspondencias. Para una integración, confirma primero la fuente del período y el mapeo de campos con evidencia del mismo padrón.

## `MINISTERIO DE TRABAJO-MENSUAL`

La hoja de datos tiene 47 columnas (`A:AU`). Usa las mismas posiciones que `PLANILLA SALARIAL`. El mensual guarda los datos como valores, salvo los aportes de caja de salud y AFP, que se calculan con fórmulas locales. La coincidencia de valores documenta el mapeo observado. El archivo no contiene fórmulas que vinculen directamente el mensual con la planilla original.

| Destino | Campos y origen |
| --- | --- |
| `A:B` | Correlativo y código de empleador. `PLANILLA SALARIAL!A:B`. |
| `C:K` | Tipo y número de documento, expedición, nacimiento, apellidos, nombres, nacionalidad y sexo. `C:K` de la original. Se observó un ajuste en la distribución entre apellido paterno y materno (`G:H`). |
| `L:U` | Jubilación, aporte a AFP, discapacidad, tutoría, ingreso, retiro, motivo de retiro, caja de salud, AFP y NUA/CUA. `L:U` de la original. |
| `V:Z` | Sucursal, clasificación laboral, cargo, modalidad y tipo de contrato. `V:Z` de la original. |
| `AA:AD` | Días y horas pagadas, haber básico y bono de antigüedad. `AA:AD` de la original. |
| `AE:AP` | Cantidades e importes de extras, nocturnidad y dominicales, bono de producción y subsidio frontera. Mismas columnas en la original. El bloque está vacío en la muestra. |
| `AQ` | Otros bonos y pagos. `PLANILLA SALARIAL!AQ`. |
| `AR` | RC-IVA. `PLANILLA SALARIAL!AR`. Todos los importes coinciden a dos decimales. |
| `AS` | Aporte a caja de salud. Fórmula local habitual `=(AC3+AD3+AQ3)*10%`. La variante de `AS2` también suma `AE2:AP2`, incluidos campos de cantidad que aparecen vacíos en la muestra. |
| `AT` | Aporte a AFP. Fórmula local `=(AC3+AD3+AQ3)*12.71%`. |
| `AU` | Otros descuentos. `PLANILLA SALARIAL!AU`. |

`FORMATO-MINISTERIO DE TRABAJO M` tiene solo encabezados (`A1:AT1`) y omite `Codigo de Empleador`. Para esa variante, `A → A` y `C:AU → B:AT`. Mantén los encabezados y recalcula las referencias de fórmula si cambian las posiciones. `FORMATO PLANILLA DE SUELDO` tiene la misma secuencia de encabezados de 46 columnas.

## `MINISTERIO DE TRABAJO-AGUINALDO`

La hoja tiene 35 columnas (`A:AI`). La parte de identificación y empleo termina en `Y` (modalidad de contrato). Los importes y meses son valores guardados, salvo `AG` y `AI`, que usan fórmulas locales.

| Destino | Campos y origen |
| --- | --- |
| `A:Y` | Mismos campos y posiciones que `PLANILLA SALARIAL!A:Y`. El ajuste de apellidos coincide con el del mensual. Los indicadores de jubilación y aporte a AFP (`L:M`) difieren de la original en algunos registros. Conserva las diferencias si reproduces esta copia y contrástalas con el padrón del período en futuras exportaciones. |
| `Z` | Promedio haber básico. Coincide fila a fila con `PLANILLA SALARIAL!AC`. Se guarda como valor, sin fórmula de promedio ni historial de meses referenciado. |
| `AA` | Promedio bono de antigüedad. Coincide fila a fila con `PLANILLA SALARIAL!AD`. Se guarda como valor. |
| `AB:AE` | Promedios de bono de producción, subsidio frontera, trabajo extraordinario y nocturno, y pago dominical trabajado. Las 66 filas tienen cero. Para rastrear esos conceptos en otra exportación, revisa `AO`, `AP`, los importes `AF/AH` y el importe `AL` de la original, respectivamente. El libro no demuestra cómo promediar esos conceptos ni qué meses intervienen. |
| `AF` | Promedio otros bonos. Está vacío aunque `PLANILLA SALARIAL!AQ` tiene registros. El importe mensual de `AQ` por sí solo no permite reconstruir un promedio del aguinaldo. |
| `AG` | Promedio total ganado. Fórmula observada `=Z2+AA2+AF2`. `AB:AE` quedan fuera de la suma. Los ceros de la muestra hacen que ambas posibles sumas coincidan. Si aparecen importes en `AB:AE`, confirma la regla aplicable antes de cambiar la fórmula. |
| `AH` | Meses trabajados. Entero guardado como valor, con casos por debajo de 12. El archivo no enlaza el campo con las fechas de ingreso o retiro ni explica cómo cuenta fracciones de mes. |
| `AI` | Total ganado después de duodécimas. Fórmula observada `=AG2/12*AH2`. Se verificaron los resultados a dos decimales en toda la muestra. |

## Verificación para una exportación

- Compara encabezados, orden y cantidad de columnas con la variante que se haya pedido. Distingue una fila con datos de una fila que solo tiene formato.
- Reconcilia cantidad de registros y correspondencia por documento. Mantén las fechas como fechas de Excel con formato de día, mes y año, los identificadores según el tipo de la plantilla y los importes como numéricos. Conserva la diferencia entre cero y celda vacía.
- Contrasta los importes a dos decimales y revisa la fórmula real de cada columna. `AS`, `AT`, `AG` y `AI` incluyen fórmulas compartidas en el XML. Resuelve la fórmula maestra y sus referencias relativas si inspeccionas el archivo directamente.
- Si el encargo exige reproducir el libro, conserva las variantes de fórmula observadas. Para un período nuevo, verifica tasas, conceptos que entran en cada base, ventana de promedios y reglas de prorrateo con la especificación que corresponda al encargo. Las fórmulas de la muestra describen el libro inspeccionado.
