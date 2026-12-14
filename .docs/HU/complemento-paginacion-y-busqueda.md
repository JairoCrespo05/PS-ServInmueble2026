# Complemento transversal — Paginación y búsqueda de listados

**Estado:** Alcance solicitado y confirmado el 12/12/2026  
**Fuente de historias:** `.docs/HU/README.md`  
**Actores:** Propietario y Administrador

Este complemento aplica a los listados de las historias HU-03, HU-04, HU-06, HU-09, HU-11, HU-17, HU-18 y HU-19. No reemplaza ni renumera esas historias.

## Requisitos complementarios

- Los listados extensos muestran como máximo 10 registros o tarjetas por página.
- La paginación se mantiene al filtrar y cada búsqueda conserva los filtros vigentes.
- Cada listado permite buscar o filtrar por los campos que presenta. En facturas se consideran inmueble, servicio/proveedor, estado y vencimiento; en usuarios, nombre, correo, rol y estado; en inmuebles y servicios, identidad, ubicación, categoría y estados; en consumos, servicio, proveedor, unidad, inmueble y propietario cuando corresponda.
- Los diálogos que muestran historiales u otras colecciones de datos ofrecen búsqueda/filtros y paginación de 10 filas, sin ampliar el acceso autorizado.
- Los paneles que presentan una cantidad intencionalmente acotada de elementos recientes conservan su límite y la acción para abrir el listado completo.

## Criterios de aceptación

### CP-LST-01 — Páginas de diez registros

```gherkin
Dado un listado con más de diez registros
Cuando el usuario lo consulta o modifica sus filtros
Entonces la página muestra como máximo diez resultados
Y puede navegar entre las páginas disponibles
Y la búsqueda y los filtros se conservan al avanzar o retroceder
```

### CP-LST-02 — Búsqueda pertinente

```gherkin
Dado un listado de una entidad
Cuando el usuario busca por un dato visible y pertinente a esa entidad
Entonces solo se muestran los registros coincidentes
Y si no hay coincidencias se informa el estado vacío sin resultados
```

### CP-LST-03 — Diálogos con colecciones

```gherkin
Dado un diálogo que presenta más de diez facturas u otros registros
Cuando se abre y se aplican sus filtros
Entonces muestra como máximo diez filas por página
Y permite buscar dentro del diálogo y navegar sus resultados
Y el servidor conserva la autorización del recurso consultado
```

### CP-LST-04 — Listados de estado fijo

```gherkin
Dado un listado cuyo alcance funcional ya limita el estado, como facturas pendientes vencidas
Cuando el usuario lo filtra
Entonces puede buscar por propietario, inmueble, servicio y fechas de vencimiento
Y el listado no incorpora estados ajenos a su definición funcional
```

## Trazabilidad de pantallas y validación

- Facturas de propietario e informe tabular: `Facturas::index()` y `Facturas::report()`.
- Métricas administrativas, detalle global vencido, consumo anual e historial de facturas: `Home::home()`, endpoints administrativos y `AdminDashboardModel`.
- Inmuebles, servicios asociados y catálogo: módulos de inmuebles y servicios.
- Usuarios y propiedades asociadas: gestión administrativa de usuarios.
- Consumo anual de propietario: informe de consumo por inmueble y servicio.

Las pruebas complementarias se encuentran en `tests/database/InvoiceManagementTest.php` y `tests/database/AdminDashboardMetricsTest.php`; los comportamientos de interfaz se validan en los listados por sus controles de búsqueda, estado vacío y paginación.
