# Cálculo del aporte AFP en planillas

La revisión comparó la columna **AE (DESCT AFP)** de `planilla de sueldos CON FORMULA.xlsx`, los importes de `planilla-2026-11 (1).xlsx` y un respaldo de la base de datos. En noviembre, el AFP guardado en el respaldo coincide al centavo con el Excel exportado para los **68 empleados**. Al recalcular ese mes con el código actual, **11 aportes cambian**.

## Qué importe usa cada parte de la fórmula

La base del cálculo es el **Total ganado** de la fila (columna `AD` en el Excel con fórmulas). Una tasa del **12,71 %** significa multiplicar por `0,1271`. Por ejemplo, el aporte base sobre Bs 10.000 es Bs 1.271,00.

Los tramos adicionales aplican su tasa únicamente sobre lo que excede su umbral. Para reproducir la planilla de noviembre, el importe que se compara con el umbral es el **Total ganado del mismo mes**.

| Componente | Cálculo por empleado |
|---|---|
| Tasa base | Total ganado × 12,71 % o 2,71 %, según la fórmula asignada |
| Primer tramo | `máx(Total ganado − 13.000, 0) × 1,15 %` |
| Segundo tramo | `máx(Total ganado − 25.000, 0) × 5,74 %` |
| Tercer tramo | `máx(Total ganado − 35.000, 0) × 11,48 %` |

**Un tramo se suma cuando figura en la fórmula del empleado y el Total ganado supera su umbral.** Si llega exactamente al umbral, el adicional es cero. Si hay varios tramos asignados, se suman sus importes y se redondea el aporte final a dos decimales.

- Con un Total ganado de **Bs 15.000** y el primer tramo asignado, el adicional es **Bs 23,00**. Con Bs 12.000, ese adicional es cero.
- Con un Total ganado de **Bs 30.000** y el segundo tramo asignado, el adicional del **5,74 %** es **Bs 287,00** sobre Bs 5.000. Si también tiene el primer tramo, se suman **Bs 195,50** sobre Bs 17.000.

## Reglas identificadas en el Excel

| Empleados en la planilla de noviembre | Tasa base | Tramos asignados |
|---:|---:|---|
| 52 | 12,71 % | Ninguno |
| 12 | 12,71 % | Primer tramo |
| 2 | 12,71 % | Los tres tramos |
| 1 | 2,71 % | Los tres tramos |
| 1 | 2,71 % | Ninguno |

Las **16 fórmulas especiales** están en `AE17`, `AE18`, `AE19`, `AE20`, `AE26`, `AE30`, `AE31`, `AE37`, `AE38`, `AE42`, `AE44`, `AE48`, `AE59`, `AE63`, `AE75` y `AE76`. Las dos fórmulas con **2,71 %** son `AE17` y `AE37`. La aplicación vincula las reglas especiales por código de empleado y las muestra en **Planillas → Fórmulas especiales de AFP**.

## Por qué varía el AFP al recalcular

El Excel con fórmulas usa el **Total ganado de la fila** para la tasa base, pero algunos adicionales llevan un importe fijo escrito dentro de la fórmula. Por ejemplo, la estructura de `AE20` es `=AD20*12.71%+(15000-13000)*1.15%`. Con esa fórmula, el adicional queda en **Bs 23,00** aunque después cambie `AD20`. Si el Total ganado del mes baja a Bs 12.000, el cálculo sobre el excedente del mes da **Bs 0,00** para ese tramo.

Los 11 casos que cambiaron en la simulación tenían en el respaldo un Total ganado guardado que coincidía con el importe fijo de su fórmula y difería del Total ganado del Excel exportado. El código actual vuelve a calcular el AFP de la planilla abierta a partir del Total ganado del mes para la tasa base y de ese importe fijo para los tramos. Ocho aportes subieron y tres bajaron. En tres de los ocho aumentos, el Total ganado del mes estaba por debajo de Bs 13.000.

La fórmula está en [PayrollCalculation.php](../app/Services/PayrollCalculation.php). [MonthlyPayrollPeriod.php](../app/Services/MonthlyPayrollPeriod.php) arma y recalcula cada fila de la planilla abierta.

## Conciliación de noviembre de 2026

| Total | Excel exportado | Recálculo con el código actual | Simulación con excedentes del mes |
|---|---:|---:|---:|
| Total ganado | Bs 638.311,77 | Bs 638.311,77 | Bs 638.311,77 |
| Aporte AFP | Bs 84.528,23 | Bs 84.990,12 | Bs 84.528,23 |
| Total descuentos | Bs 116.197,61 | Bs 116.659,50 | Bs 116.197,61 |
| Líquido pagable | Bs 522.114,16 | Bs 521.652,27 | Bs 522.114,16 |

El recálculo con importes fijos aumenta el AFP total en **Bs 461,89** y reduce el líquido pagable en la misma cantidad. La simulación con excedentes del mes reproduce los **68 importes de AFP y los totales** del Excel exportado. Para obtener ese resultado hay que usar el Total ganado vigente en **todos los tramos asignados**, incluidos el 5,74 % y el 11,48 % en los casos correspondientes.

La simulación se hizo sobre una copia temporal del respaldo. Este documento registra el criterio que reproduce noviembre. El ajuste de los tramos al Total ganado del mes queda pendiente de implementación y las planillas cerradas conservan sus importes registrados.
