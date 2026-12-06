<?php

/**
 * Cache for fingerprints and the element that shows a banned submission
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

use Tollwerk\TwAntibot\Backend\SubmissionElement;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;

if (!defined('TYPO3')) {
    die();
}

$configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
if (is_array($configuration)) {
    $system = is_array($configuration['SYS'] ?? null) ? $configuration['SYS'] : [];
    $caching = is_array($system['caching'] ?? null) ? $system['caching'] : [];
    $caches = is_array($caching['cacheConfigurations'] ?? null) ? $caching['cacheConfigurations'] : [];

    $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive($configuration, [
        'SYS' => [
            // What is meant to expire, unless the installation configures the cache itself: the fingerprints of
            // accepted submissions. Bans are decisions and live in the database
            'caching' => ['cacheConfigurations' => [
                'tw_antibot' => $caches['tw_antibot'] ?? ['frontend' => VariableFrontend::class],
            ]],
            // The submission of a ban as tables of fields
            'formEngine' => ['nodeRegistry' => [
                1546083661 => [
                    'nodeName' => 'antibotSubmission',
                    'priority' => 40,
                    'class' => SubmissionElement::class,
                ],
            ]],
        ],
    ]);
}
