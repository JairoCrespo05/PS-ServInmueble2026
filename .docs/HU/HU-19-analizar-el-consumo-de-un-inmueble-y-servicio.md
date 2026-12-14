# HU-19 — Analizar el consumo de un inmueble y servicio

**Fuente del identificador:** Índice `.docs/HU/README.md`
**Prioridad / release:** Final, según el índice
**Actor:** Propietario
**Estado:** Complemento funcional documentado a partir del pedido del 09/12/2026; los supuestos indicados quedan `[A VALIDAR]`.

## Historia

Como **propietario**, quiero elegir uno de mis inmuebles y consultar el consumo anual y mensual de cada servicio asociado, para entender el uso de servicios de ese inmueble y comparar años.

## Requisitos funcionales

### RF-HU19-01 — Selección de inmueble y acceso

El informe debe permitir buscar/seleccionar inmuebles pertenecientes al propietario autenticado. La consulta debe comprobar la propiedad en el servidor y no devolver datos de inmuebles ajenos.

### RF-HU19-02 — Consumo anual por servicio

Para el inmueble seleccionado, el informe debe mostrar cada servicio asociado con su proveedor, unidad de medida y consumo anual por año seleccionado. Debe permitir comparar dos años distintos.

El consumo se calcula sumando `facturas.consumo_periodo` por inmueble, vínculo de servicio y `periodo_facturacion`. Las facturas sin consumo informado no se suman. Los meses sin consumos registrados se presentan como “Sin datos”, no como cero.

### RF-HU19-03 — Evolución mensual y valor de barras

El informe debe presentar doce meses por servicio y año. Cada barra debe permitir conocer el valor exacto del consumo y su unidad mediante información emergente y texto accesible.

### RF-HU19-04 — Estados sin información

El sistema debe distinguir inmueble sin servicios, servicio sin consumos para los años elegidos y error de carga; debe ofrecer reintento ante errores.

## Criterios de aceptación

### CP-HU19-01 — Inmueble propio y consumo anual

```gherkin
Dado un propietario con más de un inmueble y facturas de consumo asociadas
Cuando selecciona un inmueble y dos años distintos
Entonces ve por separado cada servicio de ese inmueble
Y cada total anual coincide con la suma de sus consumos facturados en el año
Y la comparación no mezcla servicios ni inmuebles
```

### CP-HU19-02 — Meses y valor exacto

```gherkin
Dado un servicio con consumos en algunos meses y sin registros en otros
Cuando el propietario consulta el gráfico
Entonces aparecen los doce meses
Y los períodos sin registros se distinguen de un consumo cero
Y cada barra expone su valor y unidad
```

### CP-HU19-03 — Aislamiento y datos vacíos

```gherkin
Dado un propietario que intenta consultar un inmueble de otra cuenta
Cuando envía directamente el identificador de ese inmueble al informe
Entonces el servidor deniega el acceso sin revelar datos ajenos
Y si un inmueble propio no tiene consumos, el informe muestra un estado vacío explícito
```

## Supuestos y decisiones pendientes

- **[SUPUESTO]** Los años disponibles se obtienen de períodos con `consumo_periodo` informado para el inmueble; también se ofrece el año calendario vigente para permitir consultar un año en curso.
- **[SUPUESTO]** La comparación se realiza entre dos años seleccionables; no se calcula una variación porcentual, porque no se solicitó una regla para esa métrica.
- **OQ-HU19-01 — Frecuencia de facturación:** los servicios pueden liquidar períodos mensuales o bimestrales. El gráfico agrupa por mes calendario de `periodo_facturacion`, sin prorratear consumos. Confirmar si se requiere otro tratamiento.

## Trazabilidad

| Necesidad | Requisito | Criterio / implementación |
|---|---|---|
| Analizar un inmueble propio por servicio | RF-HU19-01, RF-HU19-02 | CP-HU19-01; `OwnerConsumptionReportModel::findAnnualMetricsForProperty()` |
| Interpretar el gráfico anual | RF-HU19-03 | CP-HU19-02; `owner-consumption-report.js` |
| Proteger datos y comunicar vacíos | RF-HU19-04 | CP-HU19-03; `Home::ownerConsumptionReport()` y filtro de rol `Propietario` |

### Complemento confirmado — Paginación y búsqueda de consumos (12/12/2026)

#### RF-HU19-05 — Buscar y paginar servicios del informe

El informe anual debe permitir buscar los servicios visibles por nombre, proveedor o unidad. Debe mostrar como máximo diez servicios por página; los filtros de inmueble y años siguen delimitando los datos del informe.

#### CP-HU19-04 — Filtrar el consumo anual sin mezclar servicios

```gherkin
Dado un propietario que consulta más de diez servicios de un inmueble
Cuando busca por nombre de servicio, proveedor o unidad
Entonces el informe muestra hasta diez servicios coincidentes por página
Y conserva los años comparados y la unidad de cada servicio
Y si no hay coincidencias informa que la búsqueda no obtuvo resultados
```
