<?php

/**
 * tollwerk
 *
 * @category   Tollwerk
 * @package    Tollwerk\TwAntibot
 * @subpackage Tollwerk\TwAntibot\Validation
 * @author     Joschi Kuphal <joschi@tollwerk.de>
 * @copyright  Copyright © 2026 Joschi Kuphal <joschi@tollwerk.de>
 * @license    http://opensource.org/licenses/GPL-2.0 GNU General Public License, version 2
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Validation;

use Jkphl\Antibot\Ports\Validators\HmacValidator;

/**
 * Validates the armor of a form however old it is
 *
 * jkphl/antibot caps the time a form stays valid, and it turns an armor down for its age
 * before looking at its signature. Without the cap, an armor that passes is genuine: it was
 * handed out here, and it is no younger than the minimum.
 *
 * @package    Tollwerk\TwAntibot
 * @subpackage Tollwerk\TwAntibot\Validation
 */
class AgelessHmacValidator extends HmacValidator
{
    /**
     * Maximum submission time
     *
     * @var int
     */
    const MAXIMUM_SUBMISSION = PHP_INT_MAX;
}
