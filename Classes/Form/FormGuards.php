<?php

/**
 * Guards for the forms of EXT:form that ask for protection
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Form;

use Jkphl\Antibot\Domain\Exceptions\RuntimeException;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;
use Tollwerk\TwAntibot\Exception\InvalidOptionException;
use Tollwerk\TwAntibot\Protection\Guard;
use Tollwerk\TwAntibot\Protection\GuardFactory;
use TYPO3\CMS\Extbase\Mvc\RequestInterface;
use TYPO3\CMS\Extbase\Service\ExtensionService;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Model\FormElements\Page;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

/**
 * Guards for the forms of EXT:form that ask for protection
 *
 * A form asks with the rendering option "antibot": true for the defaults, or the options of
 * Tollwerk\TwAntibot\Protection\Options. The decision lies with the form, not with the installation.
 *
 * A form submits under the namespace of the plugin that renders it, such as "tx_form_formframework", and its
 * identifier; the guard looks for the protective fields there. Only the first step of a form carries them and is
 * judged: identifiers of elements are unique in a form, and a later step can only be reached with a form state that
 * TYPO3 signs and hands out only after the first step passed.
 *
 * @phpstan-import-type Field from Guard
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final readonly class FormGuards
{
    /**
     * Rendering option a form asks for protection with
     *
     * @var string
     */
    public const string OPTION = 'antibot';

    /**
     * Types of elements whose values the record of a ban leaves out
     *
     * @var list<string>
     */
    private const array SECRETS = ['Password', 'AdvancedPassword'];

    /**
     * Fields that EXT:form and Extbase send along with every form, which the record of a ban leaves out
     *
     * @var list<string>
     */
    private const array INTERNAL = ['__state', '__currentPage', '__session', '__trustedProperties', '__referrer'];

    /**
     * Value of the form state that holds the protective fields of an accepted first step
     *
     * @var string
     */
    private const string STATE = '__antibot';

    /**
     * Constructor
     *
     * @param GuardFactory     $guards           Guards of the request
     * @param ExtensionService $extensionService Namespaces of plugins
     */
    public function __construct(private GuardFactory $guards, private ExtensionService $extensionService) {}

    /**
     * Guard of a form
     *
     * A form asks with the rendering option "antibot": a map of options, or yes as YAML or TypoScript write it, such as
     * true, 1 or "1".
     *
     * @param FormDefinition   $form    Form
     * @param RequestInterface $request Request of the plugin that renders the form
     *
     * @return Guard|null Null if the form does not ask for protection
     *
     * @throws InvalidArgumentException If a field of the form has an invalid name
     * @throws InvalidOptionException If an option is unknown or in a shape that cannot be read
     * @throws RuntimeException If the checks are set up twice
     */
    public function guard(FormDefinition $form, RequestInterface $request): ?Guard
    {
        $option = $form->getRenderingOptions()[self::OPTION] ?? null;
        $asks = \is_array($option)
            || (\is_scalar($option) && true === filter_var($option, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE));
        if (!$asks) {
            return null;
        }

        $options = \is_array($option) ? $option : [];
        $options['secrets'] = [...array_values((array) ($options['secrets'] ?? [])), ...$this->secrets($form)];

        return $this->guards->create(
            $request,
            $form->getIdentifier(),
            $options,
            [$this->namespace($request), $form->getIdentifier()],
        );
    }

    /**
     * Whether the request sends the first step of a form
     *
     * The step a request sends is the one shown last, which the form state names; TYPO3 signs it. __currentPage, the
     * step to show next, comes from the client: a bot that names a step behind the last one would skip the judgement,
     * and a person who goes back from the third step to the second would be judged without protective fields. A
     * submission without a form state counts as the first step, so that a bare POST is judged.
     *
     * @param FormDefinition   $form          Form
     * @param RequestInterface $request       Request of the plugin that renders the form
     * @param Page|null        $lastDisplayed Step shown last, from the form state; null if there is none
     *
     * @return boolean
     */
    public function isFirstStep(FormDefinition $form, RequestInterface $request, ?Page $lastDisplayed): bool
    {
        if ('POST' !== strtoupper($request->getMethod())) {
            return false;
        }

        $body = $request->getParsedBody();
        $plugin = \is_array($body) ? $body[$this->namespace($request)] ?? null : null;
        $values = \is_array($plugin) ? $plugin[$form->getIdentifier()] ?? null : null;
        if (!\is_array($values)) {
            return false;
        }

        return !$lastDisplayed instanceof Page || 0 === $lastDisplayed->getIndex();
    }

    /**
     * Keep the protective fields of an accepted first step in the form state
     *
     * TYPO3 signs the form state, so that nobody can put fields there. A finished form keeps nothing.
     *
     * @param FormRuntime $runtime  Runtime of the form
     * @param Guard       $guard    Guard of the form, with the submission accepted
     * @param boolean     $finished Whether the form goes on to its finishers
     *
     * @return void
     */
    public function keep(FormRuntime $runtime, Guard $guard, bool $finished): void
    {
        $runtime->getFormState()?->setFormValue(self::STATE, $finished ? null : $guard->sent());
    }

    /**
     * Protective fields of the accepted first step, from the form state
     *
     * @param FormRuntime $runtime Runtime of the form
     *
     * @return list<Field>|null Null if the form state keeps none
     */
    public function kept(FormRuntime $runtime): ?array
    {
        $kept = $runtime->getFormState()?->getFormValue(self::STATE);
        if (!\is_array($kept) || [] === $kept) {
            return null;
        }

        $fields = [];
        foreach ($kept as $field) {
            if (!\is_array($field) || !\is_string($field['name'] ?? null) || !\is_string($field['value'] ?? null)
                || !\is_string($field['type'] ?? null)) {
                return null;
            }

            $fields[] = ['name' => $field['name'], 'value' => $field['value'], 'type' => $field['type']];
        }

        return $fields;
    }

    /**
     * Namespace the plugin submits under
     *
     * @param ServerRequestInterface $request Request of the plugin
     *
     * @return string
     */
    public function namespace(ServerRequestInterface $request): string
    {
        if (!$request instanceof RequestInterface) {
            return 'tx_form_formframework';
        }

        return $this->extensionService->getPluginNamespace(
            $request->getControllerExtensionName(),
            $request->getPluginName(),
        );
    }

    /**
     * Identifiers of the elements of a form whose values the record of a ban leaves out, such as passwords
     *
     * @param FormDefinition $form Form
     *
     * @return list<string>
     */
    private function secrets(FormDefinition $form): array
    {
        $secrets = self::INTERNAL;
        foreach ($form->getElements() as $identifier => $element) {
            if (!\in_array($element->getType(), self::SECRETS, true)) {
                continue;
            }

            $secrets[] = (string) $identifier;
        }

        return $secrets;
    }
}
