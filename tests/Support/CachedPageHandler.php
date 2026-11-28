<?php

/**
 * Handler that answers with a page for a day in every cache, or propagates that answer out of the rendering
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Tests\Support;

use InvalidArgumentException;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\Response;

/**
 * Handler that answers with a page for a day in every cache, or propagates that answer out of the rendering
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final readonly class CachedPageHandler implements RequestHandlerInterface
{
    /**
     * Constructor
     *
     * @param boolean $propagates Whether the answer comes as a PropagateResponseException, as from throwStatus()
     */
    public function __construct(private bool $propagates = false) {}

    /**
     * Answer with a page for a day in every cache
     *
     * @param ServerRequestInterface $request Request
     *
     * @return ResponseInterface
     *
     * @throws InvalidArgumentException If a header is invalid
     * @throws PropagateResponseException If the answer is propagated
     */
    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $response = new Response()->withHeader('Cache-Control', 'public, max-age=86400');
        if ($this->propagates) {
            throw new PropagateResponseException($response, 403);
        }

        return $response;
    }
}
