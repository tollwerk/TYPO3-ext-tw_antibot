<?php

/**
 * Finisher that remembers the content of a submission once the finishers before it succeeded
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Form\Finisher;

use Jkphl\Antibot\Domain\Exceptions\RuntimeException;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Override;
use Tollwerk\TwAntibot\Exception\InvalidOptionException;
use Tollwerk\TwAntibot\Form\FormGuards;
use TYPO3\CMS\Form\Domain\Finishers\AbstractFinisher;

/**
 * Finisher that remembers the content of a submission once the finishers before it succeeded
 *
 * A finisher that fails, such as a mail that cannot be sent, ends the finishers with an error message. The content
 * of that submission must not count as received, or sending it again would be refused as a repetition. The adapter
 * therefore puts this finisher behind the others, before a redirect, which ends the request. EXT:form creates
 * finishers from the container, which hands each its services; the guard is the one of the request.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final class RememberContent extends AbstractFinisher
{
    /**
     * Identifier of the finisher
     *
     * @var string
     */
    public const string IDENTIFIER = 'AntibotRememberContent';

    /**
     * Constructor
     *
     * @param FormGuards $guards Guards of the forms, the same for the whole request
     */
    public function __construct(private readonly FormGuards $guards) {}

    /**
     * Remember the content
     *
     * @return void
     *
     * @throws InvalidArgumentException If a field of the form has an invalid name
     * @throws InvalidOptionException If an option of the form is unknown, which the judgement already ruled out
     * @throws RuntimeException If the checks are set up twice
     */
    #[Override]
    protected function executeInternal(): void
    {
        $runtime = $this->finisherContext->getFormRuntime();
        $this->guards->guard($runtime->getFormDefinition(), $runtime->getRequest())?->remember();
    }
}
