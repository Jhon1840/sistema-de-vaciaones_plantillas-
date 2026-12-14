---
name: planillas-ministerio-trabajo
description: Analiza las hojas del Ministerio de Trabajo de formatos.xlsx y prepara el informe mensual de LATCO desde un cierre del sistema. Incluye el cruce por CI, las reglas bolivianas y la validación de la plantilla OVT.
---

# Planillas del Ministerio de Trabajo

Usa `resources/excel/formatos.xlsx` como referencia privada. Esta guía describe la estructura y las fórmulas del libro. Para documentar o probar cambios, conserva solo encabezados, referencias de celda, reglas y datos sintéticos. Mantén los libros con registros reales fuera de Git.

## Origen de los datos

La referencia interna es `PLANILLA SALARIAL`. En la copia inspeccionada, la fila 1 contiene encabezados y las filas 2 a 67 contienen registros. Las dos hojas del Ministerio conservan la secuencia y los campos de documento de esos registros. El cruce se verificó en las 66 filas. Usa el tipo y número de documento para comprobar correspondencias y detectar duplicados. `A` es el correlativo y `B` está rotulado `Codigo de Empleador`.

- **Datos de identificación, laborales e importes base.** En `PLANILLA SALARIAL` están guardados como valores. El libro permite verificar su contenido y correspondencia, pero no demuestra cómo se cargaron originalmente.
- **Bono de antigüedad.** `PLANILLA SALARIAL!AD2:AD67` enlaza con `CALCULO BONO DE ANTIGUEDAD!M2:M67` en la misma fila. La hoja auxiliar guarda valores y fórmulas del tipo `=J2*K2*L2`. `J` es sueldo mínimo nacional, `K` el factor de cálculo y `L` el porcentaje. Se verificó el cruce por documento con la hoja auxiliar.
- **RC-IVA.** `PLANILLA SALARIAL!AR` contiene importes guardados y cuatro referencias directas a `RC-IVA!X`, la columna de impuesto retenido a pagar. Las referencias apuntan a filas específicas de la hoja auxiliar. Resuelve el vínculo o toma el importe de la planilla original según el alcance de la exportación. Evita inferir una relación por número de fila entre esas dos hojas.
- **Cruce con octubre de 2026.** La hoja mensual corresponde al cierre de LATCO de octubre, importado desde `PLANILLA DE SUELDOS DATA PLANA (1).xlsx`. Los 66 registros coinciden por número base del CI. El archivo operativo añade sufijos de expedición. Conserva el complemento alfanumérico cuando forme parte del documento y valida las colisiones antes de usar el número base para vincular registros. Coinciden los días pagados, el haber básico, la antigüedad, los otros bonos y el RC-IVA, tomando los importes vacíos como cero.
- **Diferencias de octubre.** El aporte AFP suma Bs 86.836,02 en el Excel y Bs 90.696,75 en el cierre. La columna `AU` del Excel coincide por fila con otros descuentos más anticipo del sistema. Los anticipos explican Bs 30.300,00 del total. La hoja auxiliar de RC-IVA tiene un encabezado de octubre de 2026 y 34 filas con campos de período de agosto de 2023. Usa el cierre para determinar el periodo de los importes.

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

## Informe mensual desde un cierre del sistema

En **Planillas**, abre un mes cerrado de LATCO y selecciona **Generar informe: Ministerio de Trabajo — Planilla mensual**. El borrador de 46 columnas toma los datos de la versión cerrada y muestra los pendientes. Para preparar la exportación final, descarga la hoja de validación del sistema, complétala y vuelve a cargarla junto con la plantilla descargada del OVT de LATCO y las referencias de los respaldos del mes. La validación se guarda por versión del cierre. Una reapertura seguida de un nuevo cierre requiere volver a validar.

### Datos aplicados en noviembre de 2026

- **Sucursal.** Los códigos se cotejaron por CI en los 66 registros de octubre y se guardaron en el catálogo de LATCO: Santa Cruz 1, Tarija 2, Cochabamba 3, La Paz 4 y Sucre 5. El informe toma la sucursal registrada en el cierre de cada persona y consulta ese catálogo.
- **Horas pagadas.** El período de noviembre tiene 8 horas por fila en la base de datos, por indicación de LATCO para reproducir octubre. El campo ya está completo en las 66 filas. Para la declaración, respalda el promedio diario con el registro del mes. Los horarios configurados combinan jornadas de 8 o 9 horas entre semana y de 4 horas los sábados. [Instructivo OVT, campo 27](https://ovt.mintrabajo.gob.bo/soporte/recursos/Instructivo%20de%20llenado%20planilla%20mensual.pdf#page=4)
- **Fecha de ingreso.** Las 66 fechas salen del cierre de noviembre, incluida la fila cuya fecha difiere del Excel de octubre. El cierre es la fuente de las fechas al preparar el borrador.
- **Novedad de ingreso.** LATCO confirmó la inclusión del nuevo empleado en el informe de noviembre. Conserva la fecha de ingreso del cierre.
- **Código de Empleador.** Si la plantilla oficial lo incluye, usa el código de empleado del cierre. Ese código coincide con la columna B del Excel de octubre en los 66 casos.

### Pendientes de la exportación final de noviembre

- **Caja de salud.** El aporte es patronal y se calcula como el 10 % del total ganado por persona. En noviembre, la base de la fórmula de octubre coincide con el total ganado de las 66 filas y ambas dan Bs 65.067,48. El cierre no tiene el aporte de caja cargado, por lo que el borrador muestra un cálculo que falta cotejar con la planilla patronal del mes. En otros períodos, la fórmula de octubre puede omitir conceptos remunerativos que formen parte del total ganado, como horas extra. Ejemplo sintético con Bs 3.300 de haber, Bs 4.158 de antigüedad y Bs 4.542 en otros bonos: la base es Bs 12.000 y la Caja es Bs 1.200. Usar solo el haber daría Bs 330. [Ley 924, art. 3](https://gacetaoficialdebolivia.gob.bo/normas/verGratis_gob/21520)
- **AFP / Gestora.** El 12,71 % fijo del Excel sirve como tasa laboral general. En noviembre, deja fuera los tramos del Aporte Nacional Solidario calculados en 12 filas y aplica la tasa general a dos filas en las que el sistema usa 2,71 %. Un caso reúne ambos factores y la diferencia supera medio centavo en 13 filas. La tasa fija de octubre sobre noviembre da Bs 82.700,76 antes de redondear por fila. En el cierre, los tramos suman Bs 8.568,08 y las tasas reducidas restan Bs 5.169,26 con respecto a la tasa general. El cierre suma Bs 86.099,58 y el borrador, Bs 86.099,56 al redondear por trabajador. Coteja los importes y el respaldo de las dos tasas reducidas con el Formulario de Pago de Contribuciones de la Gestora. [Boletín de la Gestora](https://www.gestora.bo/archivos/bajar?id=5731#page=13) · [Ley 1582](https://gacetaoficialdebolivia.gob.bo/normas/verGratis_gob/280468)
- **Ejemplos sintéticos de AFP.** Con Bs 22.000 de total ganado, el 12,71 % da Bs 2.796,20 y el primer tramo añade Bs 103,50, que es el 1,15 % sobre el excedente de Bs 9.000. El importe calculado es Bs 2.899,70. Para un caso con tasa reducida configurada y Bs 6.600 de total ganado, el 12,71 % da Bs 838,86 y el 2,71 % da Bs 178,86. El supuesto de tasa reducida requiere respaldo por persona.
- **Otros descuentos.** El borrador incluye Bs 29.400,00 en anticipos de 17 personas. El cierre tiene Bs 2.269,37 por faltas en seis personas y conserva 30 días pagados en esas filas. Coteja las seis liquidaciones y determina si el importe por faltas se registra en «Otros descuentos» o ya quedó reflejado en los días o importes pagados. Registra cada ajuste una vez. [Instructivo OVT, campos 26 y 46](https://ovt.mintrabajo.gob.bo/soporte/recursos/Instructivo%20de%20llenado%20planilla%20mensual.pdf)
- **Plantilla y validación.** Carga la plantilla del OVT de LATCO para fijar encabezados y orden. Registra los respaldos de horas, aportes y descuentos en la validación. Después descarga el Excel y el CSV del informe validado. Exporta importes con un máximo de dos decimales y conserva los archivos con datos personales en almacenamiento privado. [Manual de planillas mensuales del OVT](https://ovt.mintrabajo.gob.bo/soporte/recursos/Manual%20de%20Planillas%20Mensuales.pdf#page=10)

El borrador muestra «Aportes y descuentos por conciliar» en las 66 filas como aviso de revisión general. Sucursal, horas y fecha de ingreso ya están completas.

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
