<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Domain\Shared\Caller;
use App\Infrastructure\Logging\LogPrivacy;
use App\Domain\Instance\Enum\AssistantTool;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\AccessKeyListener;
use App\Infrastructure\Security\CaptchaVerifier;
use App\Infrastructure\Logging\RequestIdentifier;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use App\Domain\Instance\Port\InstanceSettingsRepository;

/**
 * Builds the sub-request that runs a tool through its action (see McpToolCaller).
 * The action is named directly, never found through a path, so no argument can lead to another route.
 * An administrator tool declares the secret of its route, which AdminRouteListener then requires.
 * The sub-request keeps the headers of the client, its language and its address among them, and the capabilities
 *  AccessKeyListener gave the request. A management key given as an argument replaces the one of the connection.
 *
 * @author Claude
 */
final readonly class McpRequestFactory
{
    /**
     * Arguments given to the action or to its checks on their own (see create()).
     *
     * @author Claude
     */
    private const array ROUTE_ARGUMENTS = ['identifier' => true, 'id' => true, 'enabled' => true, 'apiKey' => true];

    /**
     * Arguments of a link at the root of the request body. The others are its options.
     *
     * @author Claude
     */
    private const array LINK_ARGUMENTS = ['url' => true, 'slug' => true];

    public function __construct(private InstanceSettingsRepository $settings)
    {
    }

    /**
     * Builds the body the action expects: the arguments as they are, those of a link split between the link and its
     *  options. A link moves to the key given as `targetApiKey`, or to the one of the connection.
     *
     * @param array<array-key, mixed> $arguments
     *
     * @author Claude
     */
    private static function createBody(Request $request, McpTool $tool, array $arguments): string
    {
        if ($tool->name === AssistantTool::AttachLink) {
            $authorization = $request->headers->get('Authorization') ?? '';
            $connectionKey = Caller::readCredential($authorization, Caller::BEARER_SCHEME);
            $arguments = ['apiKey' => $arguments['targetApiKey'] ?? $connectionKey];
        }

        $linkTools = [AssistantTool::CreateLink, AssistantTool::CreateLinks, AssistantTool::UpdateLink];
        $isLink = in_array($tool->name, $linkTools, true);
        $options = $isLink ? array_diff_key($arguments, self::LINK_ARGUMENTS) : [];
        $body = array_diff_key($arguments, $options);

        if ($options !== []) {
            $body['options'] = $options;
        }

        return (string) json_encode((object) $body);
    }

    /**
     * Tells whether the assistant creates its link without the CAPTCHA, as the administrator lets it (see McpSettings).
     *  An access key that skips the CAPTCHA keeps the usual number of links.
     *
     * @author Claude
     */
    private function isCaptchaExempt(Request $request, McpTool $tool): bool
    {
        $settings = $this->settings->get();
        $isCreation = in_array($tool->name, [AssistantTool::CreateLink, AssistantTool::CreateLinks], true);

        return $isCreation && $settings->website->mcp->captchaFree && $settings->captcha->isActive()
            && !AccessKeyListener::hasCapability($request, AccessKeyCapability::CaptchaBypass);
    }

    /**
     * Builds the request the action expects from the arguments of the tool.
     *
     * @param array<array-key, mixed> $arguments
     *
     * @author Claude
     */
    public function create(Request $request, McpTool $tool, array $arguments): Request
    {
        $input = array_diff_key($arguments, self::ROUTE_ARGUMENTS);
        $readsQuery = $tool->readsQuery();

        // An attribute wins over the query string: `state` is also a filter of the search.
        $routeArguments = array_intersect_key($arguments, ['identifier' => true, 'id' => true]);

        if (array_key_exists('enabled', $arguments)) {
            $routeArguments['state'] = $arguments['enabled'] === true ? 'enable' : 'disable';
        }

        $toolRequest = new Request(
            $readsQuery ? $input : [],
            attributes: [
                '_controller' => $tool->findAction($arguments),
                CaptchaVerifier::IS_EXEMPT => $this->isCaptchaExempt($request, $tool),
                OriginListener::CREDENTIALS_ROUTE => $tool->name->isAdministrator()
                    ? OriginListener::ADMIN_API_KEY
                    : OriginListener::LINK_API_KEY,
                RequestIdentifier::ATTRIBUTE => RequestIdentifier::fromRequest($request),
                AccessKeyListener::CAPABILITIES => $request->attributes->get(AccessKeyListener::CAPABILITIES, [])
            ] + $routeArguments,
            server: $request->server->all(),
            content: $readsQuery ? '' : self::createBody($request, $tool, $input)
        );

        LogPrivacy::copy($request, $toolRequest);

        if (is_string($arguments['apiKey'] ?? null)) {
            $toolRequest->headers->set('Authorization', 'Bearer ' . $arguments['apiKey']);
        }

        return $toolRequest;
    }
}
