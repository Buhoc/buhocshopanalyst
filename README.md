# Buhoc Shop Analyst para Claude · Módulo gratuito para PrestaShop

Pregúntale a **Claude** por tu tienda PrestaShop en lenguaje normal: «¿cómo ha
ido esta semana?», «¿qué tengo que reponer?», «¿qué productos no me dejan
margen?». Este módulo añade herramientas de análisis de negocio al **servidor
MCP oficial de PrestaShop**. Claude las usa para leer tus ventas, márgenes,
stock y clientes, y te responde con cifras reales.

Son **de solo lectura**: Claude puede consultar, pero no cambiar nada. Por
defecto tampoco ve nombres ni emails de clientes.

Módulo gratuito y de código abierto (licencia MIT) de [Buhoc](https://www.buhoc.com).

📄 **Guía en PDF dentro del módulo** (español e inglés): `docs/readme_es.pdf` y `docs/readme_en.pdf`, enlazadas desde el pie de la configuración.

📖 **Guía para conectar Claude con tu tienda, paso a paso:** [www.buhoc.com/conectar-claude-prestashop-9/](https://www.buhoc.com/conectar-claude-prestashop-9/)

## Demostración en vídeo

[![Analista de tienda para Claude en PrestaShop 9](https://www.buhoc.com/wp-content/uploads/2026/12/miniatura-analista.jpg)](https://www.buhoc.com/videos-prestashop/conectar-claude-prestashop-9/)

[Ver cómo comprobar la conexión MCP y revisar ventas, margen y stock en 1 min 24 s](https://www.buhoc.com/videos-prestashop/conectar-claude-prestashop-9/)

## Qué hace

### Herramientas para Claude

El servidor MCP oficial antepone el nombre del módulo, así que Claude las ve
como `buhocshopanalyst-sales_summary`, etc.

| Herramienta | Qué responde |
|---|---|
| `shop_overview` | Ventas de hoy, 7 y 30 días, mes y año; productos agotados, valor del stock, carritos abandonados y pedidos pagados sin enviar. |
| `sales_summary` | Ventas de un periodo **comparadas** con el anterior o con el mismo periodo del año pasado: pedidos, ventas con y sin IVA, pedido medio, unidades, envíos, descuentos, devoluciones, clientes nuevos y recurrentes, y evolución por día, semana o mes. |
| `sales_breakdown` | Ventas por país, transportista, forma de pago, categoría, fabricante, grupo de clientes o tienda, con su porcentaje. |
| `top_products` | Más vendidos por ventas, unidades o **margen**, con el stock que queda. También por combinación (talla, color…). |
| `margins` | **Margen bruto** total, por categoría, los productos con menos margen y los que se venden sin precio de coste. |
| `slow_products` | Productos con stock que no se venden desde hace X días y el dinero parado en ellos. |
| `stock_forecast` | **Previsión de stock**: qué se agotará al ritmo de ventas actual, cuántos días le quedan, qué día se agota, cuánto pedir y lo que cuesta el pedido. |
| `abandoned_carts` | Carritos abandonados, su valor estimado, la tasa de abandono y los productos que más se quedan en el carrito. |
| `customer_insights` | Clientes nuevos y recurrentes, tasa de repetición, valor medio del cliente y los buenos clientes que han dejado de comprar. |

### Informes preparados (prompts)

| Prompt | Qué hace |
|---|---|
| `buhocshopanalyst-weekly_report` | Informe de la semana con lo que ha ido bien, lo que ha ido mal y tres acciones. |
| `buhocshopanalyst-restock_plan` | Plan de compras con cantidades y coste, y el stock que no se vende. |
| `buhocshopanalyst-monthly_review` | Revisión del último mes frente al anterior y al año pasado, márgenes, países, clientes y prioridades. |

### Panel en el módulo

La página del módulo muestra las mismas cifras sin necesidad de Claude:
ventas de los últimos 30 días comparadas con los 30 anteriores, gráfico por
día, más vendidos con su margen, stock que se agota en 14 días y carritos
abandonados. También indica si el servidor MCP está en marcha y si ya ha
registrado las herramientas.

### Cómo se calculan las cifras

- Solo cuentan los **pedidos válidos** (pagados o aceptados).
- Los importes van en la **moneda predeterminada**, con el cambio guardado en
  cada pedido, y **sin IVA** salvo que el nombre del dato diga otra cosa.
- El **margen** usa el precio de coste guardado en cada línea de pedido. Si es
  0, toma el precio de coste actual del producto y lo marca como estimado.
- La **previsión de stock** usa el ritmo medio de ventas del periodo elegido.
  No tiene en cuenta el plazo de entrega del proveedor ni la temporada.
- Un **carrito abandonado** es uno con productos, sin pedido y sin cambios
  desde hace al menos una hora. Su valor usa el precio base de los productos.

### Junto a PrestaShop AskAI

PrestaShop 9.2 trae el módulo oficial AskAI, con consultas básicas de ventas,
clientes e inventario. Los dos módulos conviven: este añade márgenes,
previsión de compras, comparativas con otros periodos, desgloses e informes
preparados, siempre en solo lectura.

## Requisitos

- PrestaShop 8.2 o superior y PHP 8.1 o superior.
- El módulo oficial **PrestaShop MCP Server**, instalado y en marcha.
- Una cuenta de Claude que permita conectores personalizados.

## Aviso de instalación

Al instalar o actualizar, el módulo envía a buhoc.com el dominio de la tienda,
su nombre y las versiones del módulo, de PrestaShop y de PHP. Así sabemos
cuántas tiendas lo usan. No envía datos de productos, clientes ni pedidos.
Espera como mucho 3 segundos y, si no hay conexión, la instalación sigue
igual. El código está en `sendInstallNotice()`.

## Instalación

1. Instala y activa **PrestaShop MCP Server** desde el catálogo de módulos.
2. En su configuración, vincula tu cuenta de PrestaShop, arranca el servidor
   y da acceso a tu usuario del panel.
3. Sube el ZIP de este módulo en **Módulos › Gestor de módulos › Subir un
   módulo**. Al instalarse se registra solo en el servidor MCP.
4. En Claude, ve a **Configuración › Conectores › Añadir conector
   personalizado** y pega la dirección que muestra PrestaShop MCP Server.
5. Abre la configuración de este módulo y comprueba que indica 12
   herramientas e informes. Si no, pulsa **Registrar las herramientas**.

## Privacidad

Por defecto, las herramientas identifican a los clientes solo por su ID.
Si activas **Incluir el nombre y el email de los clientes**, la lista de
clientes inactivos incluye esos datos, que llegan al proveedor de IA que
uses. Comprueba antes que tu política de privacidad lo permite.

## Multitienda

Las ventas suman todas las tiendas salvo que se pida una con `shop_id`. El
stock, los precios de coste y los nombres se leen de la tienda indicada o de
la tienda predeterminada.

## Desinstalación

Al desinstalarlo se borran sus ajustes y el servidor MCP deja de mostrar
sus herramientas. No crea tablas ni cambia ningún dato de la tienda.

## English

Install notice: on install and upgrade the module sends buhoc.com the shop domain and name and the module, PrestaShop and PHP versions, so we know how many shops use it. No product, customer or order data is sent.

Free MCP tools for PrestaShop 8.2+ that let Claude (or any MCP client
connected through the official **PrestaShop MCP Server** module) analyse
the shop: sales compared with other periods, breakdowns by country, carrier,
payment, category, manufacturer or customer group, best sellers by margin,
gross margins, products that do not sell, stock forecast with reorder
quantities, abandoned carts and customer insights, plus three ready-made
prompts. Everything is read-only, and customers are given by ID unless the
merchant allows names and emails.

PDF guide in English and Spanish inside the module (`docs/readme_en.pdf`), linked from the configuration footer.

## Licencia

MIT. Consulta el archivo [LICENSE](LICENSE).
