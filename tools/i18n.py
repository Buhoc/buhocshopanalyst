"""Genera translations/es.php del módulo. Uso: python3 tools/i18n.py (desde la raíz del módulo).

Clave de PrestaShop: strtolower('<{modulo}prestashop>' + archivo sin extensión) + '_' + md5(texto tal como está en el código).
"""
import hashlib, re, sys

MOD = 'buhocshopanalyst'
ES = {
    # buhocshopanalyst.php
    'Buhoc Shop Analyst for Claude': 'Analista de tienda para Claude de Buhoc',
    'Lets Claude answer questions about your sales, margins, stock and customers through the official PrestaShop MCP server. Read-only. Free module by Buhoc.':
        'Deja que Claude responda preguntas sobre tus ventas, márgenes, stock y clientes a través del servidor MCP oficial de PrestaShop. Solo lectura. Módulo gratuito de Buhoc.',
    'Settings saved.': 'Ajustes guardados.',
    'PrestaShop MCP Server has read the tools of this module again.': 'PrestaShop MCP Server ha vuelto a leer las herramientas de este módulo.',
    'PrestaShop MCP Server could not be reached. Open its configuration page once and try again.':
        'No se ha podido contactar con PrestaShop MCP Server. Abre una vez su página de configuración y vuelve a intentarlo.',
    'Sales without tax': 'Ventas sin IVA',
    'Orders': 'Pedidos',
    'Average order': 'Pedido medio',
    'New customers': 'Clientes nuevos',
    '%d orders': '%d pedidos',
    # configure.tpl
    'BUHOC · AI ANALYTICS': 'BUHOC · ANÁLISIS CON IA',
    'Shop Analyst for Claude': 'Analista de tienda para Claude',
    'Not installed': 'No instalado',
    'Install it from the module catalog': 'Instálalo desde el catálogo de módulos',
    'Disabled': 'Desactivado',
    'Enable it in Module Manager': 'Actívalo en el Gestor de módulos',
    'Stopped': 'Parado',
    'Start it in its configuration': 'Arráncalo en su configuración',
    'Running': 'En marcha',
    'Open its configuration': 'Abrir su configuración',
    'Tools available to Claude': 'Herramientas para Claude',
    'tools and prompts of this module': 'herramientas e informes de este módulo',
    'Not registered yet': 'Aún no registradas',
    'Access': 'Acceso',
    'Read-only': 'Solo lectura',
    'The tools cannot change anything': 'Las herramientas no pueden cambiar nada',
    'Customer data': 'Datos de clientes',
    'Names and emails': 'Nombre y email',
    'ID only': 'Solo el ID',
    'Change it in the settings below': 'Se cambia en los ajustes de abajo',
    'The official MCP server needs PrestaShop 8.2 or later and PHP 8.1 or later. Claude cannot use the tools in this shop, but the preview below works.':
        'El servidor MCP oficial necesita PrestaShop 8.2 o superior y PHP 8.1 o superior. Claude no puede usar las herramientas en esta tienda, pero las cifras de abajo funcionan.',
    'PrestaShop MCP Server does not list the tools of this module yet.': 'PrestaShop MCP Server todavía no muestra las herramientas de este módulo.',
    'Register the tools': 'Registrar las herramientas',
    'Last 30 days': 'Últimos 30 días',
    'The same figures Claude receives, compared with the previous 30 days. Only valid orders, in the default currency.':
        'Las mismas cifras que recibe Claude, comparadas con los 30 días anteriores. Solo pedidos válidos, en la moneda predeterminada.',
    'no previous data': 'sin datos anteriores',
    'Sales by day': 'Ventas por día',
    'Best sellers': 'Más vendidos',
    'Product': 'Producto',
    'Units': 'Unidades',
    'Sales': 'Ventas',
    'Margin': 'Margen',
    'Stock': 'Stock',
    'No sales in these 30 days.': 'No hay ventas en estos 30 días.',
    'Stock that runs out in 14 days': 'Stock que se agota en 14 días',
    'Per day': 'Al día',
    'Runs out': 'Se agota',
    'Order': 'Pedir',
    'Out of stock': 'Agotado',
    '%d items in total. Ask Claude for the full list.': '%d artículos en total. Pide a Claude la lista completa.',
    'Nothing will run out in the next 14 days at the pace of the last 30.': 'Al ritmo de los últimos 30 días, nada se agotará en los próximos 14.',
    'Abandoned carts': 'Carritos abandonados',
    'carts': 'carritos',
    'abandonment rate': 'tasa de abandono',
    'Left most often:': 'Los que más se quedan:',
    'The figures could not be calculated:': 'No se han podido calcular las cifras:',
    'Ask Claude': 'Pregúntale a Claude',
    'With the shop connected, write in normal language. Claude chooses the tools and explains the result.':
        'Con la tienda conectada, escribe con normalidad. Claude elige las herramientas y te explica el resultado.',
    'How did the shop do this week compared with last week?': '¿Cómo ha ido la tienda esta semana comparada con la anterior?',
    'What do I need to reorder this month, and how much will it cost?': '¿Qué tengo que reponer este mes y cuánto me costará?',
    'Which products sell a lot but leave little margin?': '¿Qué productos se venden mucho pero dejan poco margen?',
    'Which products have not sold since summer, and how much money is tied up in them?': '¿Qué productos no se venden desde el verano y cuánto dinero tengo parado en ellos?',
    "Compare this year's sales by country with last year's.": 'Compara las ventas por país de este año con las del año pasado.',
    'Which good customers have stopped buying?': '¿Qué buenos clientes han dejado de comprar?',
    'Ready-made prompts': 'Informes preparados',
    'In Claude, pick them from the + menu of the conversation:': 'En Claude, elígelos en el menú + de la conversación:',
    'Weekly report with three actions': 'Informe semanal con tres acciones',
    'Purchase plan and stock that does not sell': 'Plan de compras y stock que no se vende',
    'Monthly business review': 'Revisión mensual del negocio',
    'Connect Claude to your shop': 'Conecta Claude con tu tienda',
    'Install and enable PrestaShop MCP Server, the official module (free, PrestaShop 8.2 or later).':
        'Instala y activa PrestaShop MCP Server, el módulo oficial (gratuito, PrestaShop 8.2 o superior).',
    'In its configuration, link your PrestaShop account, start the server and give access to your back office user.':
        'En su configuración, vincula tu cuenta de PrestaShop, arranca el servidor y da acceso a tu usuario del panel.',
    'In Claude, go to Settings › Connectors › Add custom connector and paste the address that PrestaShop MCP Server shows.':
        'En Claude, ve a Configuración › Conectores › Añadir conector personalizado y pega la dirección que muestra PrestaShop MCP Server.',
    'Check that the tools of this module appear in the box above, and ask your first question.':
        'Comprueba que las herramientas de este módulo aparecen en el recuadro de arriba y haz tu primera pregunta.',
    'Step-by-step guide': 'Guía paso a paso',
    'Tools of this module': 'Herramientas de este módulo',
    'Settings': 'Ajustes',
    'Include customer names and emails': 'Incluir el nombre y el email de los clientes',
    'Off by default: Claude sees customers only by ID, enough to find them in the back office. If you turn it on, the names and emails of the inactive customers are sent to the AI provider you use; check that your privacy policy allows it.':
        'Desactivado por defecto: Claude ve a los clientes solo por su ID, suficiente para buscarlos en el panel. Si lo activas, el nombre y el email de los clientes inactivos llegan al proveedor de IA que uses; comprueba que tu política de privacidad lo permite.',
    'Save': 'Guardar',
    'Developed by': 'Desarrollado por',
}

SOURCES = (('buhocshopanalyst.php', r"\$this->l\('((?:[^'\\]|\\.)*)'\)"),
           ('views/templates/admin/configure.tpl', r"\{l s='((?:[^'\\]|\\.)*)'"))

lines, missing = [], []
for path, pattern in SOURCES:
    src = path.rsplit('/', 1)[-1].rsplit('.', 1)[0]
    for raw in dict.fromkeys(re.findall(pattern, open(path, encoding='utf-8').read())):
        text = raw.replace("\\'", "'")
        if text not in ES:
            missing.append(text)
            continue
        key = ('<{%s}prestashop>%s' % (MOD, src)).lower() + '_' + hashlib.md5(raw.encode('utf-8')).hexdigest()
        lines.append("$_MODULE['%s'] = '%s';" % (key, ES[text].replace('\\', '\\\\').replace("'", "\\'")))

if missing:
    sys.exit('Sin traducir:\n' + '\n'.join(missing))
open('translations/es.php', 'w', encoding='utf-8').write(
    '<?php\n\nglobal $_MODULE;\n$_MODULE = array();\n' + '\n'.join(sorted(lines)) + '\n')
print(len(lines), 'textos')
