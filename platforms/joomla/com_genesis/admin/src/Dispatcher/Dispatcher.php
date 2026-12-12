<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace DazzleSoftware\Component\Genesis\Administrator\Dispatcher;

use Genesis\Admin\Router;
use Genesis\Component\Admin\ModuleEditorAccess;
use Genesis\Framework\Genesis;
use Genesis\Loader;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Dispatcher\ComponentDispatcher;
use Joomla\CMS\Language\Text;

\defined('_JEXEC') or die;

/**
 * The Genesis administrator: checks the access, sets up Genesis and dispatches to the admin router.
 */
class Dispatcher extends ComponentDispatcher
{
    /**
     * The access is checked in dispatch(): template managers and module managers (restricted to the
     * module editor views) are let in too, not only the managers of com_genesis.
     */
    protected function checkAccess(): void
    {
    }

    public function dispatch(): void
    {
        $app = $this->app;
        $user = $app->getIdentity();

        $hasGenesisAccess = $user && (
            $user->authorise('core.manage', 'com_genesis')
            || $user->authorise('core.manage', 'com_templates')
        );

        // Editing a particle module makes AJAX calls to the Genesis component: module managers get
        // restricted access to the few JSON views the module editor needs (ModuleEditorAccess).
        $restricted = $user && !$hasGenesisAccess && $user->authorise('core.manage', 'com_modules');

        // ACL for Genesis admin access.
        if (!$hasGenesisAccess && !$restricted) {
            $app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');

            return;
        }

        if (!\defined('GENESIS_ADMIN_PATH')) {
            \define('GENESIS_ADMIN_PATH', JPATH_ADMINISTRATOR . '/components/com_genesis');
        }
        if (!\defined('GENESISADMIN_PATH')) {
            \define('GENESISADMIN_PATH', GENESIS_ADMIN_PATH);
        }

        // Detect Genesis Framework or fail gracefully.
        if (!class_exists('Genesis\Loader')) {
            $app->enqueueMessage(Text::sprintf('COM_GENESIS_PLUGIN_MISSING', Text::_('COM_GENESIS')), 'error');

            return;
        }

        // Initialize administrator or fail gracefully.
        try {
            Loader::setup();

            $genesis = Genesis::instance();

            if ($restricted) {
                // Same method as the admin router (POST METHOD field and X-HTTP-METHOD-OVERRIDE included).
                $method = $genesis['request']->getMethod();
                if (!ModuleEditorAccess::isAllowed($this->input->getString('view', ''), $this->input->getCmd('format', 'html'), $method)) {
                    // Thrown after the try/catch, so the request gets a real HTTP 403.
                    $forbidden = new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
                }
                $genesis['admin.restricted'] = true;
            }

            $genesis['router'] = function ($c) {
                return new Router($c);
            };
        } catch (\Exception $e) {
            $app->enqueueMessage(Text::sprintf($e->getMessage()), 'error');

            return;
        }

        if (isset($forbidden)) {
            throw $forbidden;
        }

        // Dispatch to the controller.
        /** @var Router $router */
        $router = $genesis['router'];
        $router->dispatch();
    }
}
