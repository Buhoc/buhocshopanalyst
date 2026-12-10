<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.0.1 tells Buhoc the domain where the module is upgraded. Settings stay as
 * they are.
 */
function upgrade_module_1_0_1($module)
{
    $module->sendInstallNotice('upgrade');

    return true;
}
