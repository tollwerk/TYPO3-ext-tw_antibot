<?php

/**
 * Protection of one form in one request: its protective fields and the judgement of a submission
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

use Closure;
use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException as InvalidBodyException;
use Jkphl\Antibot\Domain\Contract\ValidationResultInterface;
use Jkphl\Antibot\Domain\Exceptions\ErrorException;
use Jkphl\Antibot\Domain\Exceptions\RuntimeException;
use Jkphl\Antibot\Infrastructure\Exceptions\ContentValidationException;
use Jkphl\Antibot\Infrastructure\Exceptions\HmacValidationException;
use Jkphl\Antibot\Infrastructure\Model\InputElement;
use Jkphl\Antibot\Infrastructure\Model\ParameterPath;
use Jkphl\Antibot\Ports\Antibot;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Jkphl\Antibot\Ports\Validators\BanValidator;
use Jkphl\Antibot\Ports\Validators\DuplicateValidator;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Tollwerk\TwAntibot\Store\BanStore;
use Tollwerk\TwAntibot\Store\CacheStore;
use TYPO3\CMS\Core\Http\NormalizedParams;

/**
 * Protection of one form in one request: its protective fields and the judgement of a submission
 *
 * A form shows the fields of fields() and, when it is closed, the notice with the address of contact(). Before it
 * handles a submission it asks isSubmitted(), and then judge(); a submission it accepted in the end, it passes to
 * remember(), so that the same content is refused for a while if the form asks for that. view() has the arguments of
 * the components. A page that shows the form or its notice must stay out of caches: fields() and keepPagePrivate()
 * see to it.
 *
 * @phpstan-type Field array{name: string, value: string, type: string}
 * @phpstan-type GuardView array{
 *     fields: list<Field>,
 *     contact: string,
 *     expired: boolean,
 *     repeated: boolean,
 *     refused: boolean,
 *     level: integer,
 * }
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final class Guard
{
    /**
     * Characters of a text that the record of a ban keeps
     *
     * @var integer
     */
    private const int VALUE = 2000;

    /**
     * Bytes of the record of a submission, well below the 16 MiB of its column; a record cut short is no JSON and
     * shown as it was stored
     *
     * @var integer
     */
    private const int RECORD = 1048576;

    /**
     * Check of content each error comes from
     *
     * @var array<integer, string>
     */
    private const array CHECKS = [
        ContentValidationException::TOO_FEW_WORDS => 'plausibility',
        ContentValidationException::TOO_MANY_WORDS => 'plausibility',
        ContentValidationException::TOO_SHORT => 'plausibility',
        ContentValidationException::TOO_LONG => 'plausibility',
        ContentValidationException::TOO_MANY_LINKS => 'links',
        ContentValidationException::REPEATED_LINK => 'repeatedLinks',
        ContentValidationException::REPEATED_VALUE => 'equality',
        ContentValidationException::STOPWORD => 'stopwords',
    ];

    /**
     * Result of the checks, once run
     *
     * @var ValidationResultInterface|null
     */
    private ?ValidationResultInterface $result = null;

    /**
     * Judgement of the submission, once made
     *
     * @var Verdict|null
     */
    private ?Verdict $verdict = null;

    /**
     * Protective fields, once handed out
     *
     * @var list<Field>|null
     */
    private ?array $fields = null;

    /**
     * Fingerprint of the content remembered in this request
     *
     * @var string|null
     */
    private ?string $remembered = null;

    /**
     * Request whose content was judged: this one, or one with all values of a form with several steps
     *
     * @var ServerRequestInterface|null
     */
    private ?ServerRequestInterface $judged = null;

    /**
     * Constructor
     *
     * @param Antibot                 $antibot    Checks of the protective fields and bans, by jkphl/antibot
     * @param Antibot|null            $content    Checks of the content; none if the form asks for none
     * @param ServerRequestInterface  $request    Request
     * @param list<string>            $scope      Names the form submits its fields under
     * @param Options                 $options    Checks the form asks for
     * @param Settings                $settings   Settings of the site
     * @param BanValidator            $bans       Check for bans
     * @param BanStore                $banStore   Records of bans
     * @param DuplicateValidator|null $duplicates Check for repeated content; none if the form does not ask for it
     * @param CacheStore              $cacheStore Fingerprints of accepted submissions
     * @param LoggerInterface         $logger     Logger
     * @param Closure(): void         $onArmor    Called when the page shows the form or its notice
     */
    public function __construct(
        private readonly Antibot $antibot,
        private readonly ?Antibot $content,
        private readonly ServerRequestInterface $request,
        private readonly array $scope,
        private readonly Options $options,
        private readonly Settings $settings,
        private readonly BanValidator $bans,
        private readonly BanStore $banStore,
        private readonly ?DuplicateValidator $duplicates,
        private readonly CacheStore $cacheStore,
        private readonly LoggerInterface $logger,
        private readonly Closure $onArmor,
    ) {}

    /**
     * Protective fields: hidden fields and honeypots, with their names in the scope of the form
     *
     * A page with them must not come from a cache: they belong to one visitor and carry the time they were handed out.
     *
     * @return list<Field>
     */
    public function fields(): array
    {
        if (null !== $this->fields) {
            return $this->fields;
        }

        $this->keepPagePrivate();
        $this->fields = [];
        foreach ($this->antibot->armorInputs($this->request) as $input) {
            if (!($input instanceof InputElement)) {
                continue;
            }

            $this->fields[] = $this->field($input->getAttributes());
        }

        return $this->fields;
    }

    /**
     * Protective fields with the values the request sent, once the submission was accepted
     *
     * A form with several steps shows its first step again when a person goes back to it. Fresh fields would ask for
     * another wait before it may be sent; the fields of the accepted submission stay valid until they expire.
     *
     * @return list<Field> None unless the submission was accepted
     */
    public function sent(): array
    {
        if (Verdict::Accepted !== $this->verdict) {
            return [];
        }

        $data = $this->antibot->getData() ?? [];
        $sent = [];
        foreach ($this->fields() as $field) {
            $key = (string) preg_replace('/^.*\[([^\[\]]+)\]$/', '$1', $field['name']);
            $value = $data[$key] ?? '';
            $sent[] = [...$field, 'value' => \is_scalar($value) ? (string) $value : ''];
        }

        return $sent;
    }

    /**
     * Keep the page of the request out of caches, because it shows the form or its notice
     *
     * The notice belongs to one client as much as the fields do: from a cache, every visitor after a banned client
     * would get the notice instead of the form.
     *
     * @return void
     */
    public function keepPagePrivate(): void
    {
        ($this->onArmor)();
    }

    /**
     * Whether the request sends this form
     *
     * A form sends its fields under its scope. A request without them sends another form, or none, and must not be
     * judged: the judgement would refuse it, and ban its client, for the fields it lacks. Neither must a request with
     * another method than the form is sent with: a link with such fields would ban whoever opens it. A form without a
     * scope cannot tell its submissions from others and counts every POST.
     *
     * @return boolean
     */
    public function isSubmitted(): bool
    {
        $method = strtoupper($this->request->getMethod());
        if ([] === $this->scope) {
            return 'POST' === $method;
        }

        if ('' !== $this->options->methods && !str_ends_with('-' . $this->options->methods, '-' . $method)) {
            return false;
        }

        $body = $this->request->getParsedBody();
        $body = \is_array($body) ? $body : [];

        return null !== $this->find($body, $this->scope)
            || null !== $this->find($this->request->getQueryParams(), $this->scope);
    }

    /**
     * Address offered to a client whose form is closed
     *
     * @return string Empty if the site has none
     */
    public function contact(): string
    {
        return $this->settings->contact;
    }

    /**
     * Page a refused submission is sent to
     *
     * @return integer 0 if the notice takes the place of the form
     */
    public function refusedPage(): int
    {
        return $this->settings->refusedPage;
    }

    /**
     * Arguments of the components "twc:antibot.fields" and "twc:antibot.notice"
     *
     * @return GuardView
     */
    public function view(): array
    {
        return [
            'fields' => $this->fields(),
            'contact' => $this->settings->contact,
            'expired' => Verdict::Expired === $this->verdict,
            'repeated' => Verdict::Repeated === $this->verdict,
            'refused' => Verdict::Refused === $this->verdict,
            'level' => $this->options->level,
        ];
    }

    /**
     * Level of the heading of the notice
     *
     * @return integer From 1 to 6
     */
    public function level(): int
    {
        return $this->options->level;
    }

    /**
     * Whether the client is banned and gets the notice instead of the form, submission or not
     *
     * @return boolean
     *
     * @throws InvalidArgumentException If a field of the form has an invalid name
     */
    public function isBanned(): bool
    {
        $subject = $this->bans->getSubjectKey($this->request, $this->antibot);

        return null !== $subject && \in_array($subject, $this->result()->getBlacklists(), true);
    }

    /**
     * Judge the submission of the request, once
     *
     * A submission without the protective fields is refused: nothing was there to check, and passing it would let
     * every machine through that leaves the fields out. So is a submission from a page of another site. Neither bans
     * the client: another site can make the browser of any visitor send a form, with or without the fields.
     *
     * Only an accepted submission may be processed. An expired one goes back to the form, with what was entered and
     * fresh fields; a repeated one gets the notice that it arrived before.
     *
     * @return Verdict
     *
     * @throws DBALException If the ban cannot be recorded
     * @throws InvalidArgumentException If a field of the form has an invalid name
     * @throws InvalidBodyException If the values cannot become the body of a request, which arrays always can
     * @throws RuntimeException If the checks are set up wrongly
     */
    public function judge(): Verdict
    {
        if (!$this->verdict instanceof Verdict) {
            // The checks set up the name of the protective fields, which the content leaves out
            $this->result();
            $this->verdict = $this->decide(true, $this->withValues($this->submitted()));
        }

        return $this->verdict;
    }

    /**
     * Judge only the protective fields of the submission, once, and leave its content to judgeContent()
     *
     * A form with several steps sends its protective fields with the first step and its content over all steps. Its
     * first step is judged here, its last one with judgeContent().
     *
     * @return Verdict
     *
     * @throws DBALException If the ban cannot be recorded
     * @throws InvalidArgumentException If a field of the form has an invalid name
     */
    public function judgeFields(): Verdict
    {
        return $this->verdict ??= $this->decide(true, null);
    }

    /**
     * Judge only the content of a form, once, over all its values
     *
     * The protective fields must have passed before: in this request with judgeFields(), or on the first step of a
     * form whose later steps can only be reached with a form state that TYPO3 signs after it.
     *
     * @param array<array-key, mixed> $values Values of the form by name, within its scope
     *
     * @return Verdict The verdict on the fields if they did not pass
     *
     * @throws DBALException If the ban cannot be recorded
     * @throws InvalidArgumentException If a field of the form has an invalid name
     * @throws InvalidBodyException If the values cannot become the body of a request, which arrays always can
     */
    public function judgeContent(array $values): Verdict
    {
        if (!$this->judged instanceof ServerRequestInterface && false !== $this->verdict?->isAccepted()) {
            $this->verdict = $this->decide(false, $this->withValues($values));
        }

        return $this->verdict ?? Verdict::Accepted;
    }

    /**
     * Judgement of the submission, if it was judged
     *
     * @return Verdict|null Null before judge()
     */
    public function verdict(): ?Verdict
    {
        return $this->verdict;
    }

    /**
     * Remember the content of a submission the form accepted, if the form asks to refuse repeated content
     *
     * @return void
     *
     * @throws InvalidArgumentException If a field of the form has an invalid name
     */
    public function remember(): void
    {
        $fingerprint = $this->duplicates?->getFingerprint($this->judged ?? $this->request);
        if (null === $fingerprint) {
            return;
        }

        $this->cacheStore->remember($fingerprint, $this->options->duplicateLifetime);
        $this->remembered = $fingerprint;
    }

    /**
     * Forget the content remembered in this request, such as for a submission the form refused after all
     *
     * @return void
     */
    public function forget(): void
    {
        if (null === $this->remembered) {
            return;
        }

        $this->cacheStore->forget($this->remembered);
        $this->remembered = null;
    }

    /**
     * Whether the form asks to refuse repeated content, and remember() keeps it
     *
     * @return boolean
     */
    public function remembersContent(): bool
    {
        return $this->duplicates instanceof DuplicateValidator;
    }

    /**
     * Whether content was remembered in this request
     *
     * @return boolean
     */
    public function hasRemembered(): bool
    {
        return null !== $this->remembered;
    }

    /**
     * Judge the submission
     *
     * @param boolean                     $fields  Whether to judge the protective fields
     * @param ServerRequestInterface|null $content Request whose content to judge after them; none if null
     *
     * @return Verdict
     *
     * @throws DBALException If the ban cannot be recorded
     * @throws InvalidArgumentException If a field of the form has an invalid name
     */
    private function decide(bool $fields, ?ServerRequestInterface $content): Verdict
    {
        if ($this->isBanned()) {
            $this->logger->warning('A banned client sent a form', ['form' => $this->antibot->getPrefix()]);

            return Verdict::Banned;
        }

        if ($this->isForeign()) {
            $this->logger->warning('A submission was refused', [
                'form' => $this->antibot->getPrefix(),
                'reason' => 'Sent from a page of another site',
            ]);

            return Verdict::Refused;
        }

        $verdict = $fields ? $this->conclude($this->result(), $this->request) : Verdict::Accepted;
        if ($fields && Verdict::Accepted === $verdict) {
            $this->logAge();
        }

        if (Verdict::Accepted !== $verdict || !$content instanceof ServerRequestInterface) {
            return $verdict;
        }

        // Content is judged only once the fields passed: repeated content would otherwise spare a bot its ban
        $this->judged = $content;

        return $this->content instanceof Antibot
            ? $this->conclude($this->content->validate($content), $content)
            : Verdict::Accepted;
    }

    /**
     * Log how long the form was open before it was sent, which shows whether a longer minimum would keep bots out
     *
     * The time is the one the form was handed out at, whose signature passed. Without the check of times, nothing has
     * checked what the client sent as the time.
     *
     * @return void
     */
    private function logAge(): void
    {
        $timestamp = OptionValues::toInteger($this->antibot->getData()['ts'] ?? null);
        if (null === $timestamp || !$this->options->timing) {
            return;
        }

        $this->logger->info('The protective fields of a submission passed', [
            'form' => $this->antibot->getPrefix(),
            'seconds' => $this->antibot->getClock()->now() - $timestamp,
        ]);
    }

    /**
     * Verdict on the result of checks, and the ban it earns
     *
     * @param ValidationResultInterface $result  Result of the checks
     * @param ServerRequestInterface    $request Request that was checked, whose values the record of a ban keeps
     *
     * @return Verdict
     *
     * @throws DBALException If the ban cannot be recorded
     * @throws InvalidArgumentException If a field of the form has an invalid name
     */
    private function conclude(ValidationResultInterface $result, ServerRequestInterface $request): Verdict
    {
        if ($result->isValid()) {
            return Verdict::Accepted;
        }

        $reason = $this->reason($result);
        $verdict = self::recoverable($result);
        if (Verdict::Refused !== $verdict) {
            $this->logger->info('A submission was sent again', [
                'form' => $this->antibot->getPrefix(),
                'reason' => $reason,
            ]);

            return $verdict;
        }

        $this->logger->warning('A submission was refused', [
            'form' => $this->antibot->getPrefix(),
            'reason' => $reason,
        ]);

        // A submission without the fields may come from a page of another site, sent from the browser of a visitor
        if ($this->options->ban && !$result->isSkipped() && !$this->isSpared($result)) {
            $this->ban($reason, $request);
        }

        return Verdict::Refused;
    }

    /**
     * Whether only checks failed that refuse without a ban
     *
     * The notice is the same as after a refusal that bans, so that a bot learns nothing about the checks. Content
     * sent before earns no ban beside them either.
     *
     * @param ValidationResultInterface $result Result of the checks, not valid
     *
     * @return boolean
     */
    private function isSpared(ValidationResultInterface $result): bool
    {
        $errors = $result->getErrors();
        if ([] === $errors || $result->isBlacklisted()) {
            return false;
        }

        return array_all(
            $errors,
            fn(ErrorException $error): bool => ContentValidationException::REPEATED_CONTENT === $error->getCode()
                || \in_array(self::CHECKS[$error->getCode()] ?? '', $this->options->withoutBan, true),
        );
    }

    /**
     * Verdict on a submission that a person may cause, unless something else failed as well
     *
     * A form sent too late, or under the protective fields of another session or configuration of the form, comes back
     * for another try; the library checks the signature before the time, so a forgery fails otherwise. Content sent
     * before may come from a person who sent a form twice. Neither earns a ban. Anything else failing besides, such as
     * a filled honeypot or a form sent too early, does.
     *
     * @param ValidationResultInterface $result Result of the checks, not valid
     *
     * @return Verdict Expired or Repeated, or Refused if anything else failed
     */
    private function recoverable(ValidationResultInterface $result): Verdict
    {
        $codes = array_map(static fn(ErrorException $error): int => (int) $error->getCode(), $result->getErrors());
        $expired = [HmacValidationException::EXPIRED, HmacValidationException::STALE];
        $recoverable = [...$expired, ContentValidationException::REPEATED_CONTENT];
        if ([] === $codes || [] !== array_diff($codes, $recoverable)) {
            return Verdict::Refused;
        }

        return \in_array(ContentValidationException::REPEATED_CONTENT, $codes, true)
            ? Verdict::Repeated
            : Verdict::Expired;
    }

    /**
     * Result of the checks
     *
     * @return ValidationResultInterface
     */
    private function result(): ValidationResultInterface
    {
        return $this->result ??= $this->antibot->validate($this->request);
    }

    /**
     * Whether a page of another site sent the request
     *
     * Browsers name the site that sent a request in "Sec-Fetch-Site", and its origin in "Origin"; "null" stands for an
     * origin they keep to themselves, such as after a redirect from another site. A request without either, such as
     * from an older browser, counts as one of this site.
     *
     * @return boolean
     */
    private function isForeign(): bool
    {
        if ('cross-site' === strtolower($this->request->getHeaderLine('Sec-Fetch-Site'))) {
            return true;
        }

        $origin = strtolower(trim($this->request->getHeaderLine('Origin')));
        if ('' === $origin) {
            return false;
        }

        $params = $this->request->getAttribute('normalizedParams');
        $host = $params instanceof NormalizedParams
            ? $params->getRequestHost()
            : $this->request->getUri()->getScheme() . '://' . $this->request->getUri()->getAuthority();

        return strtolower(rtrim($host, '/')) !== $origin;
    }

    /**
     * Ban the client, with the submission for the editor who reads the record
     *
     * The record holds what the form sent under its scope, without the values of the fields the options name as secret,
     * such as passwords: an editor needs neither to judge whether a person or a machine sent it. Long values are
     * shortened, and so is the whole record, which the column takes in full that way. Without a folder for the bans,
     * and if the database fails, the submission is refused all the same, without a ban.
     *
     * @param string                 $reason  Reason
     * @param ServerRequestInterface $request Request whose values the record keeps
     *
     * @return void
     *
     * @throws InvalidArgumentException If a field of the form has an invalid name
     */
    private function ban(string $reason, ServerRequestInterface $request): void
    {
        $subject = $this->bans->getSubjectKey($this->request, $this->antibot);
        if (null === $subject) {
            return;
        }

        if (!$this->banStore->hasFolder()) {
            $this->logger->warning('A client was not banned, as the site names no folder for the bans', [
                'form' => $this->antibot->getPrefix(),
                'reason' => $reason,
            ]);

            return;
        }

        $body = $request->getParsedBody();
        $values = $this->find(\is_array($body) ? $body : [], $this->scope) ?? [];
        foreach ($this->options->secrets as $secret) {
            $values = self::without($values, array_values(new ParameterPath($secret)->getSegments()));
        }

        $submission = json_encode(
            self::shortened($values),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
                | JSON_PARTIAL_OUTPUT_ON_ERROR,
        );
        try {
            $banned = $this->banStore->ban($subject, $reason, mb_strcut((string) $submission, 0, self::RECORD));
        } catch (DBALException $exception) {
            $this->logger->error('A client could not be banned', [
                'form' => $this->antibot->getPrefix(),
                'reason' => $reason,
                'exception' => $exception,
            ]);

            return;
        }

        if (!$banned) {
            return;
        }

        // The address of the client stays out of the log; the record of the ban has it
        $this->logger->warning('A client was banned', ['form' => $this->antibot->getPrefix(), 'reason' => $reason]);
    }

    /**
     * Values with every text shortened to the characters the record of a ban keeps of it
     *
     * @param array<array-key, mixed> $values Values
     *
     * @return array<array-key, mixed>
     */
    private static function shortened(array $values): array
    {
        foreach ($values as $name => $value) {
            if (\is_array($value)) {
                $values[$name] = self::shortened($value);
            } elseif (\is_string($value) && mb_strlen($value) > self::VALUE) {
                $values[$name] = mb_substr($value, 0, self::VALUE) . ' …';
            }
        }

        return $values;
    }

    /**
     * Values the request sends under the scope of the form, without the protective fields
     *
     * @return array<array-key, mixed>
     *
     * @throws RuntimeException If the checks have not run yet
     */
    private function submitted(): array
    {
        $body = $this->request->getParsedBody();
        $values = $this->find(\is_array($body) ? $body : [], $this->scope) ?? [];
        unset($values[$this->antibot->getParameterPrefix()]);

        return $values;
    }

    /**
     * The request with values of the form in place of its body
     *
     * Values that are neither text nor a list of it, such as uploaded files, are left out: no check of content reads
     * them.
     *
     * @param array<array-key, mixed> $values Values of the form by name, within its scope
     *
     * @return ServerRequestInterface
     *
     * @throws InvalidBodyException If the values cannot become the body of a request, which arrays always can
     */
    private function withValues(array $values): ServerRequestInterface
    {
        $body = self::texts($values);
        foreach (array_reverse($this->scope) as $name) {
            $body = [$name => $body];
        }

        return $this->request->withParsedBody($body)->withQueryParams([]);
    }

    /**
     * Text values, also nested, without anything else
     *
     * @param array<array-key, mixed> $values Values
     *
     * @return array<array-key, mixed>
     */
    private static function texts(array $values): array
    {
        $texts = [];
        foreach ($values as $name => $value) {
            if (\is_array($value)) {
                $texts[$name] = self::texts($value);
            } elseif (\is_scalar($value)) {
                $texts[$name] = (string) $value;
            }
        }

        return $texts;
    }

    /**
     * Values under a path of names
     *
     * @param array<array-key, mixed> $parameters Parameters
     * @param list<string|integer>    $path       Names, outermost first; the parameters themselves if empty
     *
     * @return array<array-key, mixed>|null Null if the path leads to no array
     */
    private function find(array $parameters, array $path): ?array
    {
        foreach ($path as $name) {
            $parameters = $parameters[$name] ?? null;
            if (!\is_array($parameters)) {
                return null;
            }
        }

        return $parameters;
    }

    /**
     * Values without the one under a path of names
     *
     * @param array<array-key, mixed> $values Values
     * @param list<string|integer>    $path   Names, outermost first
     *
     * @return array<array-key, mixed>
     */
    private static function without(array $values, array $path): array
    {
        $name = array_shift($path);
        if (null === $name || !\array_key_exists($name, $values)) {
            return $values;
        }

        if ([] === $path) {
            unset($values[$name]);

            return $values;
        }

        if (\is_array($values[$name])) {
            $values[$name] = self::without($values[$name], $path);
        }

        return $values;
    }

    /**
     * Protective field with its name in the scope of the form
     *
     * @param array<array-key, mixed> $attributes Attributes from jkphl/antibot, with a name such as
     *                                            "contact_<hash>[hmac]"
     *
     * @return Field
     */
    private function field(array $attributes): array
    {
        $name = \is_string($attributes['name'] ?? null) ? $attributes['name'] : '';
        $value = $attributes['value'] ?? '';
        $type = $attributes['type'] ?? 'hidden';
        $segments = [...$this->scope, ...(array) preg_split('/[\[\]]+/', $name, -1, PREG_SPLIT_NO_EMPTY)];
        $first = (string) array_shift($segments);

        return [
            'name' => $first . implode('', array_map(
                static fn(mixed $segment): string => '[' . $segment . ']',
                $segments,
            )),
            'value' => \is_scalar($value) ? (string) $value : '',
            'type' => \is_string($type) ? $type : 'hidden',
        ];
    }

    /**
     * Reason for a refusal, for the log and the record of the ban
     *
     * @param ValidationResultInterface $result Result of the checks
     *
     * @return string
     */
    private function reason(ValidationResultInterface $result): string
    {
        $reasons = [];
        foreach ($result->getBlacklists() as $subject) {
            // The value stays out of the log; the record of the ban has it
            $parts = explode(':', $subject, 3);
            $reasons[] = 'param' === $parts[0] && isset($parts[1])
                ? \sprintf('BanValidator: a banned value in "%s"', $parts[1])
                : 'BanValidator: a banned client';
        }

        foreach ($result->getErrors() as $error) {
            $class = strrchr($error::class, '\\');
            $reasons[] = (false === $class ? $error::class : substr($class, 1)) . ': ' . $error->getMessage();
        }

        if ([] !== $reasons) {
            return implode('; ', $reasons);
        }

        return $result->isSkipped() ? 'Sent without the protective fields' : 'Refused without a reason';
    }
}
