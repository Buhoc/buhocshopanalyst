<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.0.2 shows the module version in the header and tells Buhoc the domain where
 * the module is upgraded. Settings stay as they are.
 */
function upgrade_module_1_0_2($module)
{
    $module->sendInstallNotice('upgrade');

    return true;
}
