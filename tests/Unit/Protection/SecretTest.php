<?php

/**
 * Tests of the secret that the protective fields are signed with
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Tests\Unit\Protection;

use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tollwerk\TwAntibot\Exception\MissingSecretException;
use Tollwerk\TwAntibot\Protection\Secret;

/**
 * Tests of the secret that the protective fields are signed with
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final class SecretTest extends TestCase
{
    /**
     * Configuration of TYPO3 before the test
     *
     * @var mixed
     */
    private mixed $configuration = null;

    /**
     * Keep the configuration of TYPO3
     *
     * @return void
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
    }

    /**
     * Restore the configuration of TYPO3
     *
     * @return void
     */
    #[Override]
    protected function tearDown(): void
    {
        $GLOBALS['TYPO3_CONF_VARS'] = $this->configuration;
        parent::tearDown();
    }

    /**
     * The secret is the encryption key of TYPO3
     *
     * @return void
     *
     * @throws MissingSecretException If the key is missing
     */
    #[Test]
    public function theSecretIsTheEncryptionKey(): void
    {
        $GLOBALS['TYPO3_CONF_VARS'] = ['SYS' => ['encryptionKey' => 'f00']];

        self::assertSame('f00', Secret::fromConfiguration()->key);
    }

    /**
     * Without an encryption key nothing is signed: the fields would be computed by anybody
     *
     * @return void
     *
     * @throws MissingSecretException If the key is missing
     */
    #[Test]
    public function aMissingKeyThrows(): void
    {
        $GLOBALS['TYPO3_CONF_VARS'] = ['SYS' => []];

        $this->expectException(MissingSecretException::class);
        $this->expectExceptionCode(1795881300);
        Secret::fromConfiguration();
    }

    /**
     * A key of blanks is no key
     *
     * @return void
     *
     * @throws MissingSecretException If the key is missing
     */
    #[Test]
    public function aBlankKeyThrows(): void
    {
        $this->expectException(MissingSecretException::class);
        new Secret('  ');
    }
}
