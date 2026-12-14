<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.0.3 adds the PDF guides (docs/) and the common Buhoc footer that links to them.
 * Settings stay as they are.
 */
function upgrade_module_1_0_3($module)
{
    $module->sendInstallNotice('upgrade');

    return true;
}
