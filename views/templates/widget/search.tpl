{**
 * m4p_searchsuggest
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
{assign var='m4pSsIcon' value='module:m4p_searchsuggest/views/templates/widget/_icon.tpl'}
<div class="m4p-ss" id="{$m4pSearch.uid|escape:'html':'UTF-8'}" data-m4p-ss
  data-endpoint="{$m4pSearch.endpoint|escape:'html':'UTF-8'}"
  data-cart="{$m4pSearch.cart_url|escape:'html':'UTF-8'}"
  data-token="{$static_token|escape:'html':'UTF-8'}"
  data-login="{$m4pSearch.login_url|escape:'html':'UTF-8'}"
  data-logged="{if $m4pSearch.logged}1{else}0{/if}"
  data-prices="{if $m4pSearch.prices}1{else}0{/if}"
  data-popular="{$m4pSearch.popular|escape:'html':'UTF-8'}"
  data-hint="{$m4pSearch.none_hint|escape:'html':'UTF-8'}"
  data-recent-rows="{$m4pSearch.recent_rows|intval}"
  data-ordered-rows="{$m4pSearch.ordered_rows|intval}"
  data-min="{$m4pSearch.min_length|intval}"
  data-l-popular="{l s='Frequently searched' d='Modules.M4psearchsuggest.Shop'}"
  data-l-recent="{l s='Recently searched' d='Modules.M4psearchsuggest.Shop'}"
  data-l-clear-recent="{l s='Clear' d='Modules.M4psearchsuggest.Shop'}"
  data-l-clear-recent-label="{l s='Clear recent searches' d='Modules.M4psearchsuggest.Shop'}"
  data-l-ordered="{l s='From recent orders' d='Modules.M4psearchsuggest.Shop'}"
  data-l-categories="{l s='Search in category' d='Modules.M4psearchsuggest.Shop'}"
  data-l-in="{l s='in:' d='Modules.M4psearchsuggest.Shop'}"
  data-l-products="{l s='Products' d='Modules.M4psearchsuggest.Shop'}"
  data-l-all="{l s='Show all results (%count%)' d='Modules.M4psearchsuggest.Shop'}"
  data-l-none="{l s='No results for “%query%”.' d='Modules.M4psearchsuggest.Shop'}"
  data-l-login="{l s='Price after logging in' d='Modules.M4psearchsuggest.Shop'}"
  data-l-add="{l s='Add' d='Modules.M4psearchsuggest.Shop'}"
  data-l-added="{l s='In cart' d='Modules.M4psearchsuggest.Shop'}"
  data-l-add-label="{l s='Add to cart: %name%' d='Modules.M4psearchsuggest.Shop'}"
  data-l-less="{l s='Less' d='Modules.M4psearchsuggest.Shop'}"
  data-l-more="{l s='More' d='Modules.M4psearchsuggest.Shop'}"
  data-l-qty="{l s='Quantity: %name%' d='Modules.M4psearchsuggest.Shop'}"
  data-l-error="{l s='The product could not be added. Open its page to order it.' d='Modules.M4psearchsuggest.Shop'}">
  <form class="m4p-ss__form" role="search" action="{$m4pSearch.action|escape:'html':'UTF-8'}" method="get" autocomplete="off">
    {if !$m4pSearch.rewrite}<input type="hidden" name="controller" value="search">{/if}
    <label class="m4p-ss__label" for="{$m4pSearch.uid|escape:'html':'UTF-8'}-q">
      {include file=$m4pSsIcon icon='search' size=22}
      <span class="m4p-ss__sr">{l s='Search products' d='Modules.M4psearchsuggest.Shop'}</span>
    </label>
    <input class="m4p-ss__input" id="{$m4pSearch.uid|escape:'html':'UTF-8'}-q" name="s" type="search" value="{$m4pSearch.query|escape:'html':'UTF-8'}"
      maxlength="{$m4pSearch.max_length|intval}" role="combobox" aria-autocomplete="list" aria-expanded="false"
      aria-controls="{$m4pSearch.uid|escape:'html':'UTF-8'}-list" placeholder="{$m4pSearch.placeholder|escape:'html':'UTF-8'}" enterkeyhint="search" spellcheck="false">
    <button class="m4p-ss__clear" type="button" aria-label="{l s='Clear' d='Modules.M4psearchsuggest.Shop'}"{if !$m4pSearch.query} hidden{/if}>{include file=$m4pSsIcon icon='x' size=18}</button>
    <button class="m4p-ss__go" type="submit">{l s='Search' d='Modules.M4psearchsuggest.Shop'}</button>
  </form>
  <div class="m4p-ss__list" id="{$m4pSearch.uid|escape:'html':'UTF-8'}-list" role="listbox" aria-label="{l s='Suggestions' d='Modules.M4psearchsuggest.Shop'}" hidden></div>
  <template data-m4p-ss-icons>
    <span data-icon="search">{include file=$m4pSsIcon icon='search' size=18}</span>
    <span data-icon="clock">{include file=$m4pSsIcon icon='clock' size=18}</span>
    <span data-icon="chevron-right">{include file=$m4pSsIcon icon='chevron-right' size=18}</span>
    <span data-icon="minus">{include file=$m4pSsIcon icon='minus' size=18}</span>
    <span data-icon="plus">{include file=$m4pSsIcon icon='plus' size=18}</span>
  </template>
</div>
