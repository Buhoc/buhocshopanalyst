<div class="buhoc-admin">
  <header class="bs-header"><img src="{$ba.logo|escape:'htmlall':'UTF-8'}" alt="Buhoc"><div><span class="bs-eyebrow">{l s='BUHOC · AI ANALYTICS' mod='buhocshopanalyst'} · v{$ba.version|escape:'htmlall':'UTF-8'}</span><h1>{l s='Shop Analyst for Claude' mod='buhocshopanalyst'}</h1></div><span class="bs-shop">{$ba.shop|escape:'htmlall':'UTF-8'}</span></header>

  {foreach $ba.messages as $message}
    <div class="alert alert-{$message.type|escape:'htmlall':'UTF-8'}">{$message.text|escape:'htmlall':'UTF-8'}</div>
  {/foreach}

  {assign var=st value=$ba.status}
  <div class="ba-status">
    <div class="ba-stat">
      <span class="ba-label">PrestaShop MCP Server</span>
      {if !$st.installed}
        <span class="ba-value ba-bad">{l s='Not installed' mod='buhocshopanalyst'}</span>
        <small><a href="{$st.catalog_url|escape:'htmlall':'UTF-8'}">{l s='Install it from the module catalog' mod='buhocshopanalyst'}</a></small>
      {elseif !$st.enabled}
        <span class="ba-value ba-bad">{l s='Disabled' mod='buhocshopanalyst'}</span>
        <small>{l s='Enable it in Module Manager' mod='buhocshopanalyst'}</small>
      {elseif !$st.started}
        <span class="ba-value ba-warn">{l s='Stopped' mod='buhocshopanalyst'}</span>
        <small><a href="{$st.config_url|escape:'htmlall':'UTF-8'}">{l s='Start it in its configuration' mod='buhocshopanalyst'}</a></small>
      {else}
        <span class="ba-value ba-ok">{l s='Running' mod='buhocshopanalyst'}</span>
        <small><a href="{$st.config_url|escape:'htmlall':'UTF-8'}">{l s='Open its configuration' mod='buhocshopanalyst'}</a></small>
      {/if}
    </div>
    <div class="ba-stat">
      <span class="ba-label">{l s='Tools available to Claude' mod='buhocshopanalyst'}</span>
      {if $st.registered && $st.features > 0}
        <span class="ba-value ba-ok">{$st.features|intval}</span>
        <small>{l s='tools and prompts of this module' mod='buhocshopanalyst'}</small>
      {else}
        <span class="ba-value ba-warn">0</span>
        <small>{l s='Not registered yet' mod='buhocshopanalyst'}</small>
      {/if}
    </div>
    <div class="ba-stat">
      <span class="ba-label">{l s='Access' mod='buhocshopanalyst'}</span>
      <span class="ba-value ba-ok">{l s='Read-only' mod='buhocshopanalyst'}</span>
      <small>{l s='The tools cannot change anything' mod='buhocshopanalyst'}</small>
    </div>
    <div class="ba-stat">
      <span class="ba-label">{l s='Customer data' mod='buhocshopanalyst'}</span>
      {if $ba.personal}
        <span class="ba-value ba-warn">{l s='Names and emails' mod='buhocshopanalyst'}</span>
      {else}
        <span class="ba-value ba-ok">{l s='ID only' mod='buhocshopanalyst'}</span>
      {/if}
      <small>{l s='Change it in the settings below' mod='buhocshopanalyst'}</small>
    </div>
  </div>

  {if !$st.compatible}
    <div class="alert alert-danger">{l s='The official MCP server needs PrestaShop 8.2 or later and PHP 8.1 or later. Claude cannot use the tools in this shop, but the preview below works.' mod='buhocshopanalyst'}</div>
  {elseif $st.enabled && (!$st.registered || $st.features == 0)}
    <form method="post" action="{$ba.action|escape:'htmlall':'UTF-8'}" class="alert alert-warning ba-register">
      <span>{l s='PrestaShop MCP Server does not list the tools of this module yet.' mod='buhocshopanalyst'}</span>
      <button type="submit" name="submitBuhocanalystRegister" value="1" class="btn btn-primary">{l s='Register the tools' mod='buhocshopanalyst'}</button>
    </form>
  {/if}

  {if $ba.preview}
    {assign var=pv value=$ba.preview}
    <div class="ba-card">
      <h2><i class="material-icons">insights</i> {l s='Last 30 days' mod='buhocshopanalyst'} <span class="ba-period">{$pv.from|escape:'htmlall':'UTF-8'} – {$pv.to|escape:'htmlall':'UTF-8'}</span></h2>
      <p class="ba-help">{l s='The same figures Claude receives, compared with the previous 30 days. Only valid orders, in the default currency.' mod='buhocshopanalyst'}</p>
      <div class="ba-kpis">
        {foreach $pv.kpis as $kpi}
          <div class="ba-kpi">
            <span class="ba-kpi-label">{$kpi.label|escape:'htmlall':'UTF-8'}</span>
            <span class="ba-kpi-value">{$kpi.value|escape:'htmlall':'UTF-8'}</span>
            {if $kpi.change === null}
              <span class="ba-change">{l s='no previous data' mod='buhocshopanalyst'}</span>
            {elseif $kpi.change >= 0}
              <span class="ba-change ba-up">▲ {$kpi.change|escape:'htmlall':'UTF-8'} %</span>
            {else}
              <span class="ba-change ba-down">▼ {$kpi.change_abs|escape:'htmlall':'UTF-8'} %</span>
            {/if}
          </div>
        {/foreach}
      </div>
      <div class="ba-chart" role="img" aria-label="{l s='Sales by day' mod='buhocshopanalyst'}">
        {foreach $pv.bars as $bar}<span class="ba-bar" style="height: {$bar.height|intval}%" title="{$bar.title|escape:'htmlall':'UTF-8'}"></span>{/foreach}
      </div>
    </div>

    <div class="ba-grid">
      <div class="ba-card">
        <h2><i class="material-icons">emoji_events</i> {l s='Best sellers' mod='buhocshopanalyst'}</h2>
        {if $pv.top}
          <table class="table ba-table">
            <thead><tr><th>{l s='Product' mod='buhocshopanalyst'}</th><th class="text-right">{l s='Units' mod='buhocshopanalyst'}</th><th class="text-right">{l s='Sales' mod='buhocshopanalyst'}</th><th class="text-right">{l s='Margin' mod='buhocshopanalyst'}</th><th class="text-right">{l s='Stock' mod='buhocshopanalyst'}</th></tr></thead>
            <tbody>
              {foreach $pv.top as $row}
                <tr><td>{$row.name|escape:'htmlall':'UTF-8'}</td><td class="text-right">{$row.units|intval}</td><td class="text-right">{$row.revenue|escape:'htmlall':'UTF-8'}</td><td class="text-right">{$row.margin|escape:'htmlall':'UTF-8'}</td><td class="text-right">{if $row.stock === null}–{else}{$row.stock|intval}{/if}</td></tr>
              {/foreach}
            </tbody>
          </table>
        {else}
          <p class="ba-empty">{l s='No sales in these 30 days.' mod='buhocshopanalyst'}</p>
        {/if}
      </div>

      <div class="ba-card">
        <h2><i class="material-icons">inventory_2</i> {l s='Stock that runs out in 14 days' mod='buhocshopanalyst'}</h2>
        {if $pv.stock}
          <table class="table ba-table">
            <thead><tr><th>{l s='Product' mod='buhocshopanalyst'}</th><th class="text-right">{l s='Stock' mod='buhocshopanalyst'}</th><th class="text-right">{l s='Per day' mod='buhocshopanalyst'}</th><th>{l s='Runs out' mod='buhocshopanalyst'}</th><th class="text-right">{l s='Order' mod='buhocshopanalyst'}</th></tr></thead>
            <tbody>
              {foreach $pv.stock as $row}
                <tr><td>{$row.name|escape:'htmlall':'UTF-8'}</td><td class="text-right">{$row.stock|intval}</td><td class="text-right">{$row.per_day|escape:'htmlall':'UTF-8'}</td><td>{if $row.out}<span class="ba-down">{l s='Out of stock' mod='buhocshopanalyst'}</span>{else}{$row.date|escape:'htmlall':'UTF-8'}{/if}</td><td class="text-right">{$row.order|intval}</td></tr>
              {/foreach}
            </tbody>
          </table>
          {if $pv.stock_count > 5}<p class="ba-help">{l s='%d items in total. Ask Claude for the full list.' sprintf=[$pv.stock_count] mod='buhocshopanalyst'}</p>{/if}
        {else}
          <p class="ba-empty">{l s='Nothing will run out in the next 14 days at the pace of the last 30.' mod='buhocshopanalyst'}</p>
        {/if}
        <h3>{l s='Abandoned carts' mod='buhocshopanalyst'}</h3>
        <p class="ba-carts"><strong>{$pv.carts.count|intval}</strong> {l s='carts' mod='buhocshopanalyst'} · <strong>{$pv.carts.value|escape:'htmlall':'UTF-8'}</strong>{if $pv.carts.rate !== null} · {l s='abandonment rate' mod='buhocshopanalyst'} <strong>{$pv.carts.rate|escape:'htmlall':'UTF-8'} %</strong>{/if}</p>
        {if $pv.carts.products}<p class="ba-help">{l s='Left most often:' mod='buhocshopanalyst'} {$pv.carts.products|escape:'htmlall':'UTF-8'}</p>{/if}
      </div>
    </div>
  {elseif $ba.preview_error}
    <div class="alert alert-danger">{l s='The figures could not be calculated:' mod='buhocshopanalyst'} {$ba.preview_error|escape:'htmlall':'UTF-8'}</div>
  {/if}

  <div class="ba-grid">
    <div class="ba-card">
      <h2><i class="material-icons">forum</i> {l s='Ask Claude' mod='buhocshopanalyst'}</h2>
      <p class="ba-help">{l s='With the shop connected, write in normal language. Claude chooses the tools and explains the result.' mod='buhocshopanalyst'}</p>
      <ul class="ba-questions">
        <li>{l s='How did the shop do this week compared with last week?' mod='buhocshopanalyst'}</li>
        <li>{l s='What do I need to reorder this month, and how much will it cost?' mod='buhocshopanalyst'}</li>
        <li>{l s='Which products sell a lot but leave little margin?' mod='buhocshopanalyst'}</li>
        <li>{l s='Which products have not sold since summer, and how much money is tied up in them?' mod='buhocshopanalyst'}</li>
        <li>{l s='Compare this year\'s sales by country with last year\'s.' mod='buhocshopanalyst'}</li>
        <li>{l s='Which good customers have stopped buying?' mod='buhocshopanalyst'}</li>
      </ul>
      <h3>{l s='Ready-made prompts' mod='buhocshopanalyst'}</h3>
      <p class="ba-help">{l s='In Claude, pick them from the + menu of the conversation:' mod='buhocshopanalyst'}</p>
      <ul class="ba-tools">
        <li><code>buhocshopanalyst-weekly_report</code> {l s='Weekly report with three actions' mod='buhocshopanalyst'}</li>
        <li><code>buhocshopanalyst-restock_plan</code> {l s='Purchase plan and stock that does not sell' mod='buhocshopanalyst'}</li>
        <li><code>buhocshopanalyst-monthly_review</code> {l s='Monthly business review' mod='buhocshopanalyst'}</li>
      </ul>
    </div>

    <div class="ba-card">
      <h2><i class="material-icons">link</i> {l s='Connect Claude to your shop' mod='buhocshopanalyst'}</h2>
      <ol class="ba-steps">
        <li>{l s='Install and enable PrestaShop MCP Server, the official module (free, PrestaShop 8.2 or later).' mod='buhocshopanalyst'}</li>
        <li>{l s='In its configuration, link your PrestaShop account, start the server and give access to your back office user.' mod='buhocshopanalyst'}</li>
        <li>{l s='In Claude, go to Settings › Connectors › Add custom connector and paste the address that PrestaShop MCP Server shows.' mod='buhocshopanalyst'}</li>
        <li>{l s='Check that the tools of this module appear in the box above, and ask your first question.' mod='buhocshopanalyst'}</li>
      </ol>
      <p><a href="{$ba.guide_url|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener" class="btn btn-default"><i class="material-icons">menu_book</i> {l s='Step-by-step guide' mod='buhocshopanalyst'}</a></p>
      <h3>{l s='Tools of this module' mod='buhocshopanalyst'}</h3>
      <p class="ba-tools-inline">{foreach $ba.tools as $tool}<code>{$tool|escape:'htmlall':'UTF-8'}</code> {/foreach}</p>
    </div>
  </div>

  <form method="post" action="{$ba.action|escape:'htmlall':'UTF-8'}" class="ba-card">
    <h2><i class="material-icons">settings</i> {l s='Settings' mod='buhocshopanalyst'}</h2>
    <div class="checkbox">
      <label><input type="checkbox" name="BUHOCANALYST_PERSONAL" value="1"{if $ba.personal} checked{/if}> <strong>{l s='Include customer names and emails' mod='buhocshopanalyst'}</strong></label>
    </div>
    <p class="ba-help">{l s='Off by default: Claude sees customers only by ID, enough to find them in the back office. If you turn it on, the names and emails of the inactive customers are sent to the AI provider you use; check that your privacy policy allows it.' mod='buhocshopanalyst'}</p>
    <button type="submit" name="submitBuhocanalystSettings" value="1" class="btn btn-primary">{l s='Save' mod='buhocshopanalyst'}</button>
  </form>

  <footer class="bs-footer">{l s='Developed by' mod='buhocshopanalyst'} <strong>Buhoc</strong> · {l s='Shop Analyst for Claude' mod='buhocshopanalyst'} {$ba.version|escape:'htmlall':'UTF-8'} · <a href="https://www.buhoc.com/" target="_blank" rel="noopener">buhoc.com</a></footer>
</div>
