<?php

/**
 * Guards for the forms of a request, each with the checks its form asks for
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Protection;

use Jkphl\Antibot\Domain\Exceptions\RuntimeException;
use Jkphl\Antibot\Infrastructure\Model\ParameterPath;
use Jkphl\Antibot\Ports\Antibot;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Jkphl\Antibot\Ports\Validators\BanValidator;
use Jkphl\Antibot\Ports\Validators\DuplicateValidator;
use Jkphl\Antibot\Ports\Validators\HmacValidator;
use Jkphl\Antibot\Ports\Validators\HoneypotValidator;
use Jkphl\Antibot\Ports\Validators\ParameterEqualityValidator;
use Jkphl\Antibot\Ports\Validators\ParameterLinkValidator;
use Jkphl\Antibot\Ports\Validators\ParameterPlausibilityValidator;
use Jkphl\Antibot\Ports\Validators\ParameterRepeatedLinkValidator;
use Jkphl\Antibot\Ports\Validators\ParameterSetValidator;
use Jkphl\Antibot\Ports\Validators\ParameterStopwordValidator;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Tollwerk\TwAntibot\Exception\InvalidOptionException;
use Tollwerk\TwAntibot\Store\BanStore;
use Tollwerk\TwAntibot\Store\CacheStore;
use Tollwerk\TwAntibot\Store\StopwordList;
use TYPO3\CMS\Core\Clock\RequestClock;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

/**
 * Guards for the forms of a request, each with the checks its form asks for
 *
 * A form gets the same guard for the whole request, because handing out the fields and judging a submission must agree
 * on their names. The names depend on the session of the visitor, the form, the encryption key of the installation and
 * the checks: fields taken from one form are worthless in another session, another form or after the checks changed.
 *
 * Only a session the visitor brings counts. TYPO3 starts a new one for an anonymous visitor in every request, and
 * fields handed out under it would be looked for under a name that no longer exists. Without a session the names
 * depend on the rest alone; the checks of timing, honeypots and the signature still hold. A form that is judged before
 * TYPO3 knows the session, such as a sign-in in a middleware, leaves the session out with the option "session: false".
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
#[Autoconfigure(public: true)]
final class GuardFactory
{
    /**
     * Guards by form
     *
     * @var array<string, Guard>
     */
    private array $guards = [];

    /**
     * Options each guard was created with, by form
     *
     * @var array<string, array<array-key, mixed>>
     */
    private array $options = [];

    /**
     * Constructor
     *
     * @param ConnectionPool  $connectionPool Connections to the database, for the bans
     * @param CacheStore      $cacheStore     Fingerprints of accepted submissions
     * @param StopwordList    $stopwords      Stopwords
     * @param RequestClock    $clock          Clock of TYPO3, at the start of the request
     * @param Secret          $secret         Secret the protective fields are signed with
     * @param ProtectedPage   $page           Whether the page carries protective fields
     * @param LoggerInterface $logger         Logger
     */
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly CacheStore $cacheStore,
        private readonly StopwordList $stopwords,
        private readonly RequestClock $clock,
        private readonly Secret $secret,
        private readonly ProtectedPage $page,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Guard of a form
     *
     * @param ServerRequestInterface  $request Request
     * @param string                  $form    Identifier of the form, such as "registration"
     * @param array<array-key, mixed> $options Checks the form asks for, see Options
     * @param list<string>            $scope   Names the form submits its fields under, such as
     *                                         ["tx_form_formframework", "contact"]; none if empty
     *
     * @return Guard
     *
     * @throws InvalidArgumentException If a field of the form has an invalid name
     * @throws InvalidOptionException If an option is unknown or in a shape that cannot be read
     * @throws RuntimeException If the checks are set up twice
     */
    public function create(ServerRequestInterface $request, string $form, array $options = [], array $scope = []): Guard
    {
        $key = $form . '|' . implode('|', $scope);
        if (isset($this->guards[$key])) {
            // The checks are set up once; options that differ would be ignored without a word
            if (($this->options[$key] ?? null) !== $options) {
                $this->logger->warning('A form asked for its guard again with other options, which do not apply', [
                    'form' => $form,
                ]);
            }

            return $this->guards[$key];
        }

        $this->options[$key] = $options;

        $site = $request->getAttribute('site');
        $settings = Settings::fromSite($site instanceof Site ? $site : null);
        $options = Options::fromArray($options, $settings);
        if ([] !== $options->problems) {
            $this->logger->warning('Invalid options of a form were replaced by their defaults', [
                'form' => $form,
                'problems' => $options->problems,
            ]);
        }

        $clock = new RequestTime($this->clock);
        $banStore = new BanStore($this->connectionPool, $settings->storage, $settings->banPeriod, $clock->now());

        $antibot = $this->antibot($options->session ? $this->session($request) : '', $form, $clock, $scope);
        $antibot->setClientAddress($this->address($request));
        $bans = new BanValidator($banStore);
        $antibot->addValidator($bans);
        $antibot->addValidator($this->timing($options));
        if ([] !== $options->honeypots) {
            $antibot->addValidator(new HoneypotValidator($options->honeypots));
        }

        // The content is checked apart, after the protective fields and over all values of a form with several steps
        $content = $this->antibot('', $form, $clock, $scope);
        foreach ($this->qualifyAll($scope, $options->bannedValues) as $field) {
            $content->addValidator(new BanValidator($banStore, $field, BanValidator::POST));
        }

        $duplicates = $this->addContentChecks($content, $options, $scope);

        return $this->guards[$key] = new Guard(
            $antibot,
            $options->checksContent() ? $content : null,
            $request,
            $scope,
            $options,
            $settings,
            $bans,
            $banStore,
            $duplicates,
            $this->cacheStore,
            $this->logger,
            function () use ($request): void {
                $this->page->mark();
                $instruction = $request->getAttribute('frontend.cache.instruction');
                if (!($instruction instanceof CacheInstruction)) {
                    return;
                }

                $instruction->disableCache('EXT:tw_antibot: A page with protective fields belongs to one visitor');
            },
        );
    }

    /**
     * Instance of jkphl/antibot for a form
     *
     * @param string       $unique Session the names of the fields depend on; empty for none
     * @param string       $form   Name of the form
     * @param RequestTime  $clock  Clock
     * @param list<string> $scope  Names the form submits its fields under
     *
     * @return Antibot
     *
     * @throws InvalidArgumentException If the scope is invalid
     * @throws RuntimeException If the instance is set up already
     */
    private function antibot(string $unique, string $form, RequestTime $clock, array $scope): Antibot
    {
        $antibot = new Antibot($unique, $form);
        $antibot->setClock($clock);
        $antibot->setSecret($this->secret->key);
        $antibot->setLogger(new LibraryLogger($this->logger));
        if ([] !== $scope) {
            $antibot->setParameterScope(...$scope);
        }

        return $antibot;
    }

    /**
     * Add the checks of content the form asks for
     *
     * @param Antibot      $antibot Checks
     * @param Options      $options Options
     * @param list<string> $scope   Names the form submits its fields under
     *
     * @return DuplicateValidator|null Check for repeated content, if the form asks for it
     *
     * @throws InvalidArgumentException If a field of the form has an invalid name
     */
    private function addContentChecks(Antibot $antibot, Options $options, array $scope): ?DuplicateValidator
    {
        if ([] !== $options->plausibility) {
            $rules = [];
            foreach ($options->plausibility as $field => $limits) {
                $rules[(string) new ParameterPath(self::qualify($scope, $field))] = $limits;
            }

            $antibot->addValidator(new ParameterPlausibilityValidator($rules, ParameterPlausibilityValidator::POST));
        }

        $this->addLinkChecks($antibot, $options, $scope);

        if ([] !== $options->equality) {
            $antibot->addValidator(new ParameterEqualityValidator(
                $this->qualifyAll($scope, $options->equality),
                $options->equalityTolerance,
                ParameterEqualityValidator::POST,
            ));
        }

        if ([] !== $options->expected) {
            $set = new ParameterSetValidator($options->expected, ParameterSetValidator::POST, $scope);
            if ($options->tolerateUnexpected) {
                $set->tolerateUnexpected();
            }

            if ($options->requireComplete) {
                $set->requireComplete();
            }

            $antibot->addValidator($set);
        }

        if ([] !== $options->stopwords) {
            $antibot->addValidator(new ParameterStopwordValidator(
                $this->stopwords,
                $this->qualifyAll($scope, $options->stopwords),
                ParameterStopwordValidator::POST,
            ));
        }

        if ([] === $options->duplicates) {
            return null;
        }

        $duplicates = new DuplicateValidator(
            $this->cacheStore,
            $this->qualifyAll($scope, $options->duplicates),
            DuplicateValidator::POST,
        );
        $antibot->addValidator($duplicates);

        return $duplicates;
    }

    /**
     * Add the checks of links the form asks for
     *
     * @param Antibot      $antibot Checks
     * @param Options      $options Options
     * @param list<string> $scope   Names the form submits its fields under
     *
     * @return void
     *
     * @throws InvalidArgumentException If a field of the form has an invalid name
     */
    private function addLinkChecks(Antibot $antibot, Options $options, array $scope): void
    {
        // One check has one maximum for all of its fields
        $fields = [];
        foreach ($options->links as $field => $maximum) {
            $fields[$maximum][] = (string) $field;
        }

        foreach ($fields as $maximum => $names) {
            $antibot->addValidator(new ParameterLinkValidator(
                $this->qualifyAll($scope, $names),
                $maximum,
                ParameterLinkValidator::POST,
            ));
        }

        if ([] === $options->repeatedLinks) {
            return;
        }

        $antibot->addValidator(new ParameterRepeatedLinkValidator(
            $this->qualifyAll($scope, $options->repeatedLinks),
            ParameterRepeatedLinkValidator::POST,
        ));
    }

    /**
     * Path of a field in the scope of the form
     *
     * @param list<string> $scope Names the form submits its fields under
     * @param string       $field Name of the field in the form, such as "message" or "address[city]"
     *
     * @return list<string>
     */
    private static function qualify(array $scope, string $field): array
    {
        return array_values([...$scope, ...array_map(strval(...), new ParameterPath($field)->getSegments())]);
    }

    /**
     * Paths of fields in the scope of the form
     *
     * @param list<string> $scope  Names the form submits its fields under
     * @param list<string> $fields Names of the fields in the form
     *
     * @return list<list<string>>
     */
    private function qualifyAll(array $scope, array $fields): array
    {
        return array_map(static fn(string $field): array => self::qualify($scope, $field), $fields);
    }

    /**
     * Check of the timing and the order of request methods
     *
     * @param Options $options Options
     *
     * @return HmacValidator
     *
     * @throws InvalidArgumentException If the times or methods are invalid, which the options rule out
     */
    private function timing(Options $options): HmacValidator
    {
        $hmac = new HmacValidator();
        $methods = array_values(array_filter(
            explode('-', strtoupper($options->methods)),
            static fn(string $method): bool => '' !== $method,
        ));
        if ([] !== $methods) {
            $hmac->setMethodVector($methods[0], $methods[1] ?? $methods[0]);
        }

        if ($options->timing) {
            $hmac->setSubmissionTimes($options->maximum, $options->minimum, $options->followup);
        }

        return $hmac;
    }

    /**
     * Session the visitor brings
     *
     * @param ServerRequestInterface $request Request
     *
     * @return string Identifier of the session; empty for a visitor without one
     */
    private function session(ServerRequestInterface $request): string
    {
        $user = $request->getAttribute('frontend.user');
        if (!$user instanceof FrontendUserAuthentication) {
            return '';
        }

        $session = $user->getSession();

        return $session->isNew() ? '' : $session->getIdentifier();
    }

    /**
     * Address of the client, as TYPO3 resolves it behind the proxies it trusts
     *
     * Behind a reverse proxy, REMOTE_ADDR is the proxy and the same for every visitor: a ban on it would lock out
     * everybody.
     *
     * @param ServerRequestInterface $request Request
     *
     * @return string|null Null if unknown
     */
    private function address(ServerRequestInterface $request): ?string
    {
        $params = $request->getAttribute('normalizedParams');
        $address = $params instanceof NormalizedParams
            ? $params->getRemoteAddress()
            : ($request->getServerParams()['REMOTE_ADDR'] ?? null);

        return \is_string($address) && '' !== $address ? $address : null;
    }
}
