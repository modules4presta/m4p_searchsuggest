{**
 * m4p_searchsuggest
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
{strip}
{if $m4pSearch.theme_icons}
  {include file='_partials/icon.tpl' icon=$icon icon_size=$size icon_class='m4p-ss__ic'}
{else}
  <svg class="m4p-icon m4p-ss__ic" width="{$size|intval}" height="{$size|intval}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    {if $icon == 'search'}<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
    {elseif $icon == 'x'}<path d="M18 6 6 18"/><path d="m6 6 12 12"/>
    {elseif $icon == 'clock'}<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>
    {elseif $icon == 'chevron-right'}<path d="m9 18 6-6-6-6"/>
    {elseif $icon == 'minus'}<path d="M5 12h14"/>
    {elseif $icon == 'plus'}<path d="M5 12h14"/><path d="M12 5v14"/>{/if}
  </svg>
{/if}
{/strip}
