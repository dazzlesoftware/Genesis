<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin\Events;

use Genesis\Component\Controller\RestfulControllerInterface;
use Genesis\Framework\Assignments;
use Genesis\Framework\Genesis;
use Genesis\Framework\Theme;
use Genesis\Component\Event\Event;

/**
 * The admin.assignments.save event: the assignments of an outline were saved.
 * @package Genesis\Admin\Events
 */
class AssignmentsEvent extends Event
{
    /** @var Genesis */
    public Genesis $genesis;
    /** @var Theme */
    public Theme $theme;
    /** @var RestfulControllerInterface */
    public RestfulControllerInterface $controller;
    /** @var Assignments */
    public Assignments $assignments;
}
