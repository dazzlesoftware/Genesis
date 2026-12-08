<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

defined('_JEXEC') or die;

// genesis:site-override custom/html
// A site keeps its own version of this file at the same path under the template's custom/ folder
// (custom/html/layouts/joomla/system/message.php), which template updates never touch; this file then hands over to it.
if (is_file(dirname(__DIR__, 4) . '/custom/html/layouts/joomla/system/message.php')) {
    include dirname(__DIR__, 4) . '/custom/html/layouts/joomla/system/message.php';

    return;
}

// Delegate to Joomla so message markup, accessibility, and web assets stay current.
include JPATH_ROOT . '/layouts/joomla/system/message.php';
