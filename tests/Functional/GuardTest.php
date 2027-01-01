<?php

/**
 * A guard hands out protective fields, judges a submission and bans the client of a refused one
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Tests\Functional;

use DateTimeImmutable;
use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException;
use Jkphl\Antibot\Domain\Exceptions\RuntimeException;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException as AntibotArgumentException;
use Override;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tollwerk\TwAntibot\Exception\MissingSecretException;
use Tollwerk\TwAntibot\Protection\Guard;
use Tollwerk\TwAntibot\Protection\GuardFactory;
use Tollwerk\TwAntibot\Protection\ProtectedPage;
use Tollwerk\TwAntibot\Protection\Secret;
use Tollwerk\TwAntibot\Protection\Verdict;
use Tollwerk\TwAntibot\Store\BanKind;
use Tollwerk\TwAntibot\Store\BanStore;
use Tollwerk\TwAntibot\Store\CacheStore;
use Tollwerk\TwAntibot\Store\StopwordList;
use Tollwerk\TwAntibot\Tests\Support\CollectingLogger;
use Tollwerk\TwAntibot\Tests\Support\SessionUser;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Exception\NoSuchCacheException;
use TYPO3\CMS\Core\Clock\RequestClock;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception as CoreException;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Session\UserSession;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * A guard hands out protective fields, judges a submission and bans the client of a refused one
 *
 * Every visit and every submission is a request of its own, with a factory of its own, as in TYPO3.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final class GuardTest extends FunctionalTestCase
{
    /**
     * Address of the client
     *
     * @var string
     */
    private const string CLIENT = '203.0.113.7';

    /**
     * Checks of the form in the tests: the shortest times jkphl/antibot allows, which the tests wait for
     *
     * @var array<string, mixed>
     */
    private const array OPTIONS = ['times' => ['minimum' => 3, 'followup' => 1]];

    /**
     * Extensions under test
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $testExtensionsToLoad = ['tollwerk/tw-base', 'tollwerk/tw-antibot'];

    /**
     * Extensions of the core that tw_base needs
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $coreExtensionsToLoad = ['filemetadata'];

    /**
     * Whether the page of the last visit carries protective fields
     *
     * @var ProtectedPage|null
     */
    private ?ProtectedPage $page = null;

    /**
     * Time of the next request
     *
     * @var integer
     */
    private int $now = 1795000000;

    /**
     * Seconds a visitor waits before sending a form
     *
     * @var integer
     */
    private int $wait = 5;

    /**
     * Folder of the bans on the site
     *
     * @var integer
     */
    private int $storage = 3;

    /**
     * Seconds that a preview moves the time of the context ahead, as with ADMCMD_simTime
     *
     * @var integer
     */
    private int $simulated = 0;

    /**
     * Secret the fields are signed with
     *
     * @var Secret
     */
    private Secret $secret;

    /**
     * Logger of the guards; none if null
     *
     * @var CollectingLogger|null
     */
    private ?CollectingLogger $logger = null;

    /**
     * Set up the secret of the tests
     *
     * @return void
     *
     * @throws MissingSecretException If the secret is empty, which it is not
     */
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->secret = new Secret('secret of the tests');
    }

    /**
     * The fields are a hidden field and two honeypots under the names of the form, and their page stays out of caches
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function theFieldsKeepTheirPageOutOfCaches(): void
    {
        $request = $this->request('GET');
        $guard = $this->guard($request, self::OPTIONS);
        $fields = $guard->fields();

        self::assertSame(['email', 'url', 'hidden', 'hidden'], array_column($fields, 'type'));
        foreach ($fields as $field) {
            self::assertMatchesRegularExpression(
                '/^tx_test\[contact_[0-9a-f]{40}\]\[(email|homepage|hmac|ts)\]$/',
                $field['name'],
            );
        }

        self::assertSame($fields, $guard->fields(), 'The fields are handed out once per request');
        self::assertSame(
            [
                'fields' => $fields,
                'contact' => 'antibot@example.org',
                'expired' => false,
                'repeated' => false,
                'refused' => false,
                'level' => 2,
            ],
            $guard->view(),
        );
        $instruction = $request->getAttribute('frontend.cache.instruction');
        self::assertInstanceOf(CacheInstruction::class, $instruction);
        self::assertFalse($instruction->isCachingAllowed());
        self::assertTrue($this->page?->isProtected());
        self::assertFalse($guard->isBanned());
    }

    /**
     * A submission with the fields of the form is accepted and bans nobody
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aSubmissionWithTheFieldsIsAccepted(): void
    {
        $guard = $this->submit(['message' => 'Hello, I would like to come.'], self::OPTIONS);

        self::assertNull($guard->verdict());
        self::assertSame(Verdict::Accepted, $guard->judge());
        self::assertSame(Verdict::Accepted, $guard->verdict());
        self::assertFalse($guard->judge()->isClosed());
        self::assertSame([], $this->bans());
    }

    /**
     * A submission without the fields is refused, but bans nobody: another site may have sent it from a browser
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aSubmissionWithoutTheFieldsIsRefused(): void
    {
        $request = $this->request('POST', ['tx_test' => ['message' => 'Cheap pills', 'from' => 'spam@example.org']]);
        $guard = $this->guard($request, self::OPTIONS);

        self::assertTrue($guard->isSubmitted());
        self::assertSame(Verdict::Refused, $guard->judge());
        self::assertTrue($guard->judge()->isClosed());
        self::assertSame([], $this->bans());
    }

    /**
     * A refused submission bans its client until the ban ends; the record holds what the form sent, without secrets
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aBanRecordsTheSubmissionWithoutSecrets(): void
    {
        $options = [...self::OPTIONS, 'secrets' => ['password', 'login[pin]']];
        $guard = $this->submit(
            ['message' => 'Cheap pills', 'password' => 'hunter2', 'login[pin]' => '1234', 'login[name]' => 'ada'],
            $options,
            ['homepage' => 'https://spam.example.org/'],
        );

        self::assertSame(Verdict::Refused, $guard->judge());
        $bans = $this->bans();
        self::assertCount(1, $bans);
        self::assertSame(self::CLIENT, $bans[0]['value'] ?? null);
        self::assertSame(BanKind::Address->value, $bans[0]['property'] ?? null);
        self::assertSame(3, $bans[0]['pid'] ?? null, 'The ban lies in the folder of the site');
        $data = json_decode(\is_string($bans[0]['data'] ?? null) ? $bans[0]['data'] : '', true);
        self::assertIsArray($data);
        self::assertSame('Cheap pills', $data['message'] ?? null);
        self::assertSame(['name' => 'ada'], $data['login'] ?? null);
        self::assertArrayNotHasKey('password', $data);
        self::assertArrayNotHasKey('tx_test', $data, 'The record holds the values under the scope of the form');

        $visit = $this->guard($this->request('GET'), $options);
        self::assertTrue($visit->isBanned());
        self::assertSame(Verdict::Banned, $visit->judge());
    }

    /**
     * A submission from a page of another site is refused even with the fields, but bans nobody
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aSubmissionFromAnotherSiteIsRefused(): void
    {
        foreach ([
            ['Sec-Fetch-Site' => 'cross-site'],
            ['Origin' => 'https://evil.example'],
            ['Origin' => 'null'],
        ] as $headers) {
            $guard = $this->submit(['message' => 'Hello'], self::OPTIONS, [], $headers);
            self::assertSame(Verdict::Refused, $guard->judge(), (string) json_encode($headers));
        }

        self::assertSame([], $this->bans());
        $same = ['Origin' => 'http://localhost', 'Sec-Fetch-Site' => 'same-origin'];
        self::assertSame(Verdict::Accepted, $this->submit(['message' => 'Hello'], self::OPTIONS, [], $same)->judge());
    }

    /**
     * A request sends the form if it carries the scope of the form and has the method the form is sent with
     *
     * A link with the fields of a form that is sent with POST would otherwise ban whoever opens it.
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aRequestSendsTheFormWithItsScope(): void
    {
        self::assertFalse($this->guard($this->request('GET'), self::OPTIONS)->isSubmitted());
        $other = $this->request('POST', ['tx_other' => ['q' => 'x']]);
        self::assertFalse($this->guard($other, self::OPTIONS)->isSubmitted());
        $own = $this->request('POST', ['tx_test' => ['q' => 'x']]);
        self::assertTrue($this->guard($own, self::OPTIONS)->isSubmitted());
        $query = $this->request('GET')->withQueryParams(['tx_test' => ['q' => 'x']]);
        self::assertFalse($this->guard($query, self::OPTIONS)->isSubmitted());
        self::assertTrue($this->guard($query, ['methods' => 'GET-GET'])->isSubmitted());
    }

    /**
     * A page that shows only the notice stays out of caches as well
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function theNoticeKeepsItsPageOutOfCaches(): void
    {
        $request = $this->request('GET');
        $this->guard($request, self::OPTIONS)->keepPagePrivate();

        $instruction = $request->getAttribute('frontend.cache.instruction');
        self::assertInstanceOf(CacheInstruction::class, $instruction);
        self::assertFalse($instruction->isCachingAllowed());
        self::assertTrue($this->page?->isProtected());
    }

    /**
     * A form that asks for its guard again gets the same one; other options do not apply and are logged
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aGuardIsCreatedOncePerForm(): void
    {
        $logger = new CollectingLogger();
        $factory = $this->factory($logger);
        $request = $this->request('GET');
        $guard = $factory->create($request, 'contact', self::OPTIONS, ['tx_test']);

        self::assertSame($guard, $factory->create($request, 'contact', self::OPTIONS, ['tx_test']));
        self::assertSame([], $logger->records);
        self::assertSame($guard, $factory->create($request, 'contact', ['ban' => false], ['tx_test']));
        self::assertSame(['warning'], array_column($logger->records, 'level'));
    }

    /**
     * Invalid options fall back to their defaults and are logged once per form; a misspelt method no longer breaks it
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function invalidOptionsAreLoggedAndReplaced(): void
    {
        $logger = new CollectingLogger();
        $options = ['methods' => 'GET - POST ', 'times' => ['minimum' => 0, 'maximum' => 7200]];
        $guard = $this->factory($logger)->create($this->request('GET'), 'contact', $options, ['tx_test']);

        self::assertNotSame([], $guard->fields());
        self::assertSame(['warning'], array_column($logger->records, 'level'));
        $problems = $logger->records[0]['context']['problems'] ?? null;
        self::assertIsArray($problems);
        self::assertCount(2, $problems, 'The methods are trimmed; the times are bounded');
        self::assertSame(Verdict::Accepted, $this->submit(['message' => 'Hi'], ['methods' => 'GET - POST'])->judge());
    }

    /**
     * A banned value refuses a submission in the fields the form checks for it, and bans the client
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aBannedValueRefusesASubmission(): void
    {
        GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable(BanStore::TABLE)
            ->insert(BanStore::TABLE, ['pid' => 3, 'property' => BanKind::Value->value, 'value' => 'spam@example.org']);
        $values = ['message' => 'Hello', 'email' => ' Spam@Example.org '];
        self::assertSame(Verdict::Accepted, $this->submit($values, self::OPTIONS)->judge(), 'Unless the form asks');

        $options = [...self::OPTIONS, 'bannedValues' => ['parameters' => ['email']]];
        self::assertSame(Verdict::Accepted, $this->submit(['message' => 'spam@example.org'], $options)->judge());
        self::assertSame(Verdict::Refused, $this->submit($values, $options)->judge());
        $bans = $this->bans();
        self::assertSame([BanKind::Value->value, BanKind::Address->value], array_column($bans, 'property'));
        $reason = $bans[1]['error'] ?? null;
        self::assertIsString($reason);
        self::assertStringContainsString('a banned value in "tx_test[email]"', $reason);
        self::assertStringNotContainsString('spam@example.org', $reason, 'The reason leaves out the value');
        self::assertTrue($this->guard($this->request('GET'), $options)->isBanned());
    }

    /**
     * A preview with a simulated time moves neither the clock of the fields nor the ends of bans
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aSimulatedTimeMovesNothing(): void
    {
        $guard = $this->submit(['message' => 'Hello'], self::OPTIONS, ['homepage' => 'https://spam.example.org/']);
        self::assertSame(Verdict::Refused, $guard->judge());

        $this->simulated = 45 * 86400;
        self::assertTrue($this->guard($this->request('GET'), self::OPTIONS)->isBanned(), 'The ban stays');
        self::assertCount(1, $this->bans());

        $this->storage = 4;
        self::assertSame(Verdict::Accepted, $this->submit(['message' => 'Hello'], self::OPTIONS)->judge());
    }

    /**
     * Without a folder for the bans a submission is refused all the same, without a ban, and with a warning
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function withoutAFolderNobodyIsBanned(): void
    {
        $this->storage = 0;
        $this->logger = new CollectingLogger();
        $guard = $this->submit(['message' => 'Hello'], self::OPTIONS, ['homepage' => 'https://spam.example.org/']);

        self::assertSame(Verdict::Refused, $guard->judge());
        self::assertSame([], $this->bans());
        self::assertContains(
            'A client was not banned, as the site names no folder for the bans',
            array_column($this->logger->records, 'message'),
        );
        self::assertFalse($this->guard($this->request('GET'), self::OPTIONS)->isBanned());
    }

    /**
     * The record of a ban keeps the beginning of a long value
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aBanShortensLongValues(): void
    {
        $message = str_repeat("\u{1}ä", 3000);
        $guard = $this->submit(['message' => $message], self::OPTIONS, ['homepage' => 'https://spam.example.org/']);

        self::assertSame(Verdict::Refused, $guard->judge());
        $data = json_decode(\is_string($this->bans()[0]['data'] ?? null) ? $this->bans()[0]['data'] : '', true);
        self::assertIsArray($data);
        self::assertSame(mb_substr($message, 0, 2000) . ' …', $data['message'] ?? null);
    }

    /**
     * A filled honeypot is refused; a form that does not ban leaves the client alone
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aFilledHoneypotIsRefused(): void
    {
        $options = [...self::OPTIONS, 'ban' => false];
        $guard = $this->submit(['message' => 'Hello'], $options, ['homepage' => 'https://spam.example.org/']);

        self::assertSame(Verdict::Refused, $guard->judge());
        self::assertSame([], $this->bans());
        self::assertFalse($this->guard($this->request('GET'), $options)->isBanned());
    }

    /**
     * An enabled stopword refuses a submission whose checked fields contain it
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aStopwordRefusesASubmission(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Stopwords.csv');
        $options = [...self::OPTIONS, 'ban' => false, 'stopwords' => ['parameters' => ['message']]];

        $stopwords = new StopwordList(GeneralUtility::makeInstance(ConnectionPool::class));
        self::assertSame(['casino*'], $stopwords->getStopwords());
        self::assertSame(Verdict::Refused, $this->submit(['message' => 'Visit our Casinos'], $options)->judge());
        self::assertSame(Verdict::Accepted, $this->submit(['message' => 'Hello world'], $options)->judge());
        self::assertSame(Verdict::Accepted, $this->submit(['name' => 'Casino', 'message' => 'Hi'], $options)->judge());
    }

    /**
     * Each check of content the form asks for refuses what breaks it, and accepts what keeps to it
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function theChecksOfContentRefuseWhatBreaksThem(): void
    {
        $checks = [
            'plausibility' => [
                ['plausibility' => ['message' => ['minWords' => 3]]],
                ['message' => 'Hi'],
                ['message' => 'Hello, I would like to come.'],
            ],
            'links' => [
                ['links' => ['parameters' => ['message'], 'maximum' => 1]],
                ['message' => 'See https://a.example.org/ and https://b.example.org/'],
                ['message' => 'See https://a.example.org/'],
            ],
            'a link in a field without any' => [
                ['links' => ['parameters' => ['name' => 0, 'message' => 1]]],
                ['name' => 'Big win > https://a.example.org/x', 'message' => 'Hello'],
                ['name' => 'Ada', 'message' => 'See https://www.example.org/x'],
            ],
            'too many links beside a field without any' => [
                ['links' => ['parameters' => ['name' => 0, 'message' => 1]]],
                ['name' => 'Ada', 'message' => 'https://a.example.org/ https://b.example.org/'],
                ['name' => 'Ada', 'message' => 'See https://a.example.org/'],
            ],
            'repeatedLinks' => [
                ['repeatedLinks' => ['parameters' => ['name', 'message']]],
                ['name' => 'Big win > https://a.example.org/x', 'message' => 'Congrats >> https://a.example.org/x'],
                ['name' => 'https://a.example.org/x', 'message' => 'See https://b.example.org/x'],
            ],
            'a link instead of words' => [
                ['plausibility' => ['message' => ['minWords' => 5]]],
                ['message' => 'Congrats > https://a.example.org/WtS88rxvlWLPJWOTc'],
                ['message' => 'Please have a look at https://a.example.org/x'],
            ],
            'equality' => [
                ['equality' => ['parameters' => ['name', 'message']]],
                ['name' => 'Cheap pills', 'message' => 'Cheap pills'],
                ['name' => 'Ada', 'message' => 'Cheap pills'],
            ],
            'parameterSet' => [
                ['parameterSet' => ['expected' => ['name', 'message'], 'requireComplete' => true]],
                ['name' => 'Ada'],
                ['name' => 'Ada', 'message' => 'Hello'],
            ],
            'nested parameterSet' => [
                ['parameterSet' => ['expected' => ['name', 'address[city]'], 'requireComplete' => true]],
                ['name' => 'Ada', 'address[street]' => 'Main'],
                ['name' => 'Ada', 'address[city]' => 'Nuremberg'],
            ],
        ];

        foreach ($checks as $check => [$options, $refused, $accepted]) {
            $options = [...self::OPTIONS, 'ban' => false, ...$options];
            self::assertSame(Verdict::Refused, $this->submit($refused, $options)->judge(), $check);
            self::assertSame(Verdict::Accepted, $this->submit($accepted, $options)->judge(), $check);
        }
    }

    /**
     * Content a person may send as well is refused without a ban, unless the form says otherwise or a check for bots
     * fails besides; the visitor sees the same either way
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function contentIsRefusedWithoutABan(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Stopwords.csv');
        $content = ['name' => 'See https://a.example.org/x', 'message' => 'See https://a.example.org/x'];
        $options = [
            ...self::OPTIONS,
            'plausibility' => ['message' => ['minWords' => 5]],
            'links' => ['parameters' => ['name' => 0]],
            'repeatedLinks' => ['parameters' => ['name', 'message']],
            'equality' => ['parameters' => ['name', 'message']],
            'stopwords' => ['parameters' => ['message']],
        ];

        $spared = $this->submit($content, $options);
        self::assertSame(Verdict::Refused, $spared->judge());
        self::assertSame([], $this->bans());
        self::assertFalse($spared->isBanned());

        $strict = $this->submit($content, [...$options, 'withoutBan' => ['links']]);
        self::assertSame(Verdict::Refused, $strict->judge());
        self::assertCount(1, $this->bans(), 'A check the form does not name bans');
        self::assertSame(
            array_diff_key($spared->view(), ['fields' => true]),
            array_diff_key($strict->view(), ['fields' => true]),
            'The notice does not tell a ban from a refusal without one',
        );
    }

    /**
     * A stopword bans, whatever else fails besides, unless the form spares it
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aCheckForBotsBansBesideContent(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Stopwords.csv');
        $options = [
            ...self::OPTIONS,
            'plausibility' => ['message' => ['minWords' => 5]],
            'stopwords' => ['parameters' => ['message']],
        ];

        $spared = [...$options, 'withoutBan' => ['plausibility', 'stopwords']];
        self::assertSame(Verdict::Refused, $this->submit(['message' => 'Casino'], $spared)->judge());
        self::assertSame([], $this->bans(), 'A form may spare stopwords as well');

        self::assertSame(Verdict::Refused, $this->submit(['message' => 'Casino'], $options)->judge());
        self::assertCount(1, $this->bans());
    }

    /**
     * A filled honeypot bans, even if the content would be refused without a ban
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aHoneypotBansBesideContent(): void
    {
        $options = [...self::OPTIONS, 'plausibility' => ['message' => ['minWords' => 5]]];
        $trapped = $this->submit(['message' => 'Hi'], $options, ['email' => 'bot@example.org']);

        self::assertSame(Verdict::Refused, $trapped->judge());
        self::assertCount(1, $this->bans());
    }

    /**
     * The log has the seconds a form was open before it was sent, and nothing about the client
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function theLogHasTheSecondsAFormWasOpen(): void
    {
        $this->wait = 42;
        $this->logger = new CollectingLogger();
        $this->submit(['message' => 'Hello'], self::OPTIONS)->judge();

        $expected = [
            'level' => 'info',
            'message' => 'The protective fields of a submission passed',
            'context' => ['form' => 'contact', 'seconds' => 42],
        ];
        self::assertSame([$expected], $this->passed());

        $this->logger = new CollectingLogger();
        $this->submit(['message' => 'Hello'], ['times' => false])->judge();
        $this->submit(['message' => 'Hello'], self::OPTIONS, ['email' => 'bot@example.org'])->judge();
        self::assertSame([], $this->passed(), 'Neither a form without times nor a refused one has an age to log');
    }

    /**
     * A person who took longer than the form allows gets it back without a ban; the form shows an explanation
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aLateSubmissionComesBackWithoutABan(): void
    {
        $this->wait = 3601;
        $late = $this->submit(['message' => 'Hello'], self::OPTIONS);

        self::assertSame(Verdict::Expired, $late->judge());
        self::assertFalse($late->judge()->isAccepted());
        self::assertFalse($late->judge()->isClosed(), 'The form comes back instead of the notice');
        self::assertTrue($late->view()['expired']);
        self::assertNotSame([], $late->view()['fields'], 'The form gets fresh fields');
        self::assertSame([], $this->bans());

        $trapped = $this->submit(['message' => 'Hello'], self::OPTIONS, ['email' => 'bot@example.org']);
        self::assertSame(Verdict::Refused, $trapped->judge(), 'A filled honeypot is refused even when late');
        self::assertCount(1, $this->bans());
    }

    /**
     * A form sent under the fields of another configuration, such as after the checks changed, comes back without a
     * ban; one sent too early is still refused and bans
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aStaleSubmissionComesBackButAnEarlyOneBans(): void
    {
        $changed = [...self::OPTIONS, 'honeypots' => ['website' => 'url']];
        $stale = $this->submit(['message' => 'Hello'], self::OPTIONS, [], [], $changed);
        self::assertSame(Verdict::Expired, $stale->judge());
        self::assertTrue($stale->view()['expired']);
        self::assertSame([], $this->bans());

        $this->wait = 1;
        self::assertSame(Verdict::Refused, $this->submit(['message' => 'Hello'], self::OPTIONS)->judge());
        self::assertCount(1, $this->bans(), 'A form sent faster than a person can is refused and bans');
    }

    /**
     * A form without the check of times takes a submission at once, which a form with it refuses
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aFormMayLeaveOutTheTimes(): void
    {
        $this->wait = 0;

        self::assertSame(Verdict::Refused, $this->submit(['message' => 'Hi'], ['ban' => false])->judge());
        $untimed = $this->submit(['message' => 'Hi'], ['ban' => false, 'times' => false]);
        self::assertSame(Verdict::Accepted, $untimed->judge());
    }

    /**
     * The names of the fields depend on the session the visitor brings, unless the form leaves the session out
     *
     * @return void
     *
     * @throws CoreException If the visitor cannot be created
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function aFormMayLeaveOutTheSession(): void
    {
        $user = new SessionUser(UserSession::createFromRecord('session-of-ada', ['ses_id' => 'x']));
        $visitor = self::request('GET')->withAttribute('frontend.user', $user);

        $anonymous = self::request('GET');
        self::assertNotSame($this->names($anonymous, self::OPTIONS), $this->names($visitor, self::OPTIONS));
        $options = [...self::OPTIONS, 'session' => false];
        self::assertSame($this->names($anonymous, $options), $this->names($visitor, $options));
    }

    /**
     * Content the form accepted is refused when it comes again, until the form forgets it
     *
     * @return void
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    #[Test]
    public function repeatedContentIsClosedUntilForgotten(): void
    {
        $options = [...self::OPTIONS, 'duplicates' => ['parameters' => ['message']]];
        $first = $this->submit(['message' => 'Hello, I would like to come.'], $options);
        self::assertSame(Verdict::Accepted, $first->judge());
        self::assertFalse($first->hasRemembered());
        $first->remember();
        self::assertTrue($first->hasRemembered());

        $again = $this->submit(['message' => '  hello, I would like to come. '], $options);
        self::assertSame(Verdict::Repeated, $again->judge());
        self::assertTrue($again->judge()->isClosed());
        self::assertTrue($again->view()['repeated'], 'The notice says the content arrived');
        self::assertFalse($again->isBanned());
        self::assertSame([], $this->bans(), 'Content sent twice earns no ban');

        $first->forget();
        self::assertFalse($first->hasRemembered());
        $forgotten = $this->submit(['message' => 'Hello, I would like to come.'], $options);
        self::assertSame(Verdict::Accepted, $forgotten->judge());

        $plain = $this->submit(['message' => 'Hello'], self::OPTIONS);
        $plain->remember();
        self::assertFalse($plain->hasRemembered(), 'A form that does not refuse repeated content remembers nothing');

        $first->remember();
        $values = ['message' => 'Hello, I would like to come.'];
        $trapped = $this->submit($values, $options, ['email' => 'bot@example.org']);
        self::assertSame(Verdict::Refused, $trapped->judge(), 'Repeated content spares no bot its ban');
        self::assertCount(1, $this->bans());
    }

    /**
     * Records of the log about submissions whose protective fields passed
     *
     * @return list<array{level: mixed, message: string, context: array<array-key, mixed>}>
     */
    private function passed(): array
    {
        return array_values(array_filter(
            $this->logger->records ?? [],
            static fn(array $record): bool => str_contains($record['message'], 'protective fields of a submission'),
        ));
    }

    /**
     * Names of the protective fields of the form "contact" in a request of its own
     *
     * @param ServerRequest        $request Request
     * @param array<string, mixed> $options Checks of the form
     *
     * @return list<string>
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws InvalidArgumentException If a class cannot be instantiated
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    private function names(ServerRequest $request, array $options): array
    {
        return array_column($this->guard($request, $options)->fields(), 'name');
    }

    /**
     * Visit the form and send it with its fields
     *
     * @param array<string, string> $values    Values of the form, by name within the form
     * @param array<string, mixed>  $options   Checks of the form
     * @param array<string, string> $honeypots Values of the honeypots
     * @param array<string, string> $headers   Headers of the submission, as a browser would send them
     * @param array<string, mixed>  $changed   Checks of the form when it is sent, if they changed meanwhile
     *
     * @return Guard Guard of the submission
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws InvalidArgumentException If the request is invalid
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     */
    private function submit(
        array $values,
        array $options,
        array $honeypots = [],
        array $headers = [],
        ?array $changed = null,
    ): Guard {
        $query = '';
        foreach ($this->guard($this->request('GET'), $options)->fields() as $field) {
            $name = (string) preg_replace('/^.*\[(\w+)\]$/', '$1', $field['name']);
            $query .= '&' . rawurlencode($field['name']) . '=' . rawurlencode($honeypots[$name] ?? $field['value']);
        }

        foreach ($values as $name => $value) {
            $query .= '&' . rawurlencode('tx_test[' . preg_replace('/\[/', '][', $name, 1) . ']') . '='
                . rawurlencode($value);
        }

        parse_str($query, $body);
        $this->now += $this->wait;

        $request = $this->request('POST', $body);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $this->guard($request, $changed ?? $options);
    }

    /**
     * Guard of the form "contact" in a request of its own
     *
     * @param ServerRequest        $request Request
     * @param array<string, mixed> $options Checks of the form
     *
     * @return Guard
     *
     * @throws AntibotArgumentException If a field has an invalid name
     * @throws NoSuchCacheException If the cache is missing
     * @throws RuntimeException If the checks are set up twice
     * @throws InvalidArgumentException If a class cannot be instantiated
     */
    private function guard(ServerRequest $request, array $options): Guard
    {
        return $this->factory($this->logger ?? new NullLogger())->create($request, 'contact', $options, ['tx_test']);
    }

    /**
     * Factory of the guards of a request of its own
     *
     * @param LoggerInterface $logger Logger
     *
     * @return GuardFactory
     *
     * @throws NoSuchCacheException If the cache is missing
     * @throws InvalidArgumentException If a class cannot be instantiated
     */
    private function factory(LoggerInterface $logger): GuardFactory
    {
        $this->page = new ProtectedPage();
        $simulated = new DateTimeImmutable()->setTimestamp($this->now + $this->simulated);
        GeneralUtility::makeInstance(Context::class)->setAspect('date', new DateTimeAspect($simulated));
        $connectionPool = GeneralUtility::makeInstance(ConnectionPool::class);

        return new GuardFactory(
            $connectionPool,
            new CacheStore(GeneralUtility::makeInstance(CacheManager::class)->getCache('tw_antibot')),
            new StopwordList($connectionPool),
            new RequestClock(new DateTimeImmutable()->setTimestamp($this->now)),
            $this->secret,
            $this->page,
            $logger,
        );
    }

    /**
     * Request of the client on a site with a folder for bans and a contact address
     *
     * @param string                  $method Method
     * @param array<array-key, mixed> $body   Parsed body
     *
     * @return ServerRequest
     *
     * @throws InvalidArgumentException If the request is invalid
     */
    private function request(string $method, array $body = []): ServerRequest
    {
        $server = ['REMOTE_ADDR' => self::CLIENT, 'HTTP_HOST' => 'localhost', 'REQUEST_METHOD' => $method];
        $settings = SiteSettings::createFromSettingsTree([
            'twAntibot' => ['storage' => $this->storage, 'contact' => 'antibot@example.org'],
        ]);
        $request = new ServerRequest('http://localhost/contact', $method, 'php://input', [], $server);

        return $request->withParsedBody($body)
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams($server))
            ->withAttribute('site', new Site('main', 1, ['base' => 'http://localhost/'], $settings))
            ->withAttribute('frontend.cache.instruction', new CacheInstruction());
    }

    /**
     * Records of bans
     *
     * @return list<array<string, mixed>>
     *
     * @throws DBALException If the database fails
     * @throws InvalidArgumentException If a class cannot be instantiated
     */
    private function bans(): array
    {
        $query = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(BanStore::TABLE);
        // The bans end by the clock of the test, which the restrictions of TYPO3 do not know
        $query->getRestrictions()->removeAll();

        return array_values($query->select('pid', 'property', 'value', 'error', 'data')
            ->from(BanStore::TABLE)
            ->executeQuery()
            ->fetchAllAssociative());
    }
}
