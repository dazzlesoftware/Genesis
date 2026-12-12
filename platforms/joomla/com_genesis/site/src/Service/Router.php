<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace DazzleSoftware\Component\Genesis\Site\Service;

use Joomla\CMS\Component\Router\RouterInterface;

\defined('_JEXEC') or die;

/**
 * The router of the particle menu item: the menu item is the whole URL. Extra path segments are
 * not found (the dispatcher answers 404 for genesis_not_found).
 */
class Router implements RouterInterface
{
    /**
     * Created by the RouterFactory with the application, the menu and more, which are not needed.
     */
    public function __construct(mixed ...$arguments)
    {
    }

    /**
     * @param array $query
     * @return array
     */
    public function preprocess($query)
    {
        return $query;
    }

    /**
     * @param array $query
     * @return array
     */
    public function build(&$query)
    {
        unset($query['view']);

        return [];
    }

    /**
     * @param array $segments
     * @return array
     */
    public function parse(&$segments)
    {
        if ($segments) {
            // Joomla 4+ checks that the router used every segment.
            $segments = [];

            return ['genesis_not_found' => 1];
        }

        return [];
    }
}
