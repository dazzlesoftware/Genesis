<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin\Events;

/**
 * The old, misspelled name of AssignmentsEvent, kept for listeners that type-hint it: the
 * admin.assignments.save event is an instance of this class, so it matches both names.
 *
 * @deprecated Type-hint AssignmentsEvent.
 * @package Genesis\Admin\Events
 */
class AssigmentsEvent extends AssignmentsEvent
{
}
