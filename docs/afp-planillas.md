# Cálculo del aporte AFP en planillas

La planilla abierta calcula el AFP a partir del **Total ganado del mes** de cada empleado. La tasa base general es **12,71 %**. Los códigos **17 y 56** de LATCO, identificados como jubilados, usan **2,71 %**. Ambas tasas base usan los mismos tramos progresivos.

```text
AFP = Total ganado × tasa base
    + máx(Total ganado − 13.000, 0) × 1,15 %
    + máx(Total ganado − 25.000, 0) × 5,74 %
    + máx(Total ganado − 35.000, 0) × 11,48 %
```

Cada tramo se aplica al excedente sobre su umbral. Si el Total ganado alcanza exactamente el umbral, ese tramo aporta cero. Se suman los componentes y se redondea el AFP a dos decimales al final.

Con un Total ganado de **Bs 40.337,73** y la tasa base general:

```text
40.337,73 × 12,71 %
+ (40.337,73 − 13.000) × 1,15 %
+ (40.337,73 − 25.000) × 5,74 %
+ (40.337,73 − 35.000) × 11,48 %
= Bs 6.934,47
```

Las referencias fijas en los tramos de la fórmula anterior producían diferencias en 11 aportes al recalcular noviembre. Con los excedentes del mes, los **68 aportes** de `planilla-2026-11.xlsx` coinciden al centavo.

| Importe de noviembre de 2026 | Total |
|---|---:|
| Total ganado | Bs 638.311,77 |
| Aporte AFP | Bs 84.528,23 |
| Total descuentos | Bs 116.197,61 |
| Líquido pagable | Bs 522.114,16 |

El cálculo está en [PayrollCalculation.php](../app/Services/PayrollCalculation.php). La pantalla **Planillas → Fórmulas especiales de AFP** muestra la fórmula general y la tasa reducida de los jubilados. Las planillas cerradas muestran los importes guardados en el cierre.
