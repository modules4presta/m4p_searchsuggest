<?php

/**
 * m4p_searchsuggest
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

/** The phrase length that opens the suggestions and the quantity with "Add" become settings, starting as before. */
function upgrade_module_1_1_0($module): bool
{
    if (!Configuration::hasKey('M4P_SS_MIN_LENGTH')) {
        Configuration::updateValue('M4P_SS_MIN_LENGTH', 2);
    }
    if (!Configuration::hasKey('M4P_SS_QUICK_ADD')) {
        Configuration::updateValue('M4P_SS_QUICK_ADD', 1);
    }

    return true;
}
