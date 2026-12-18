<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * The AI agent behind an event whose `visitorKind` is {@see VisitorKind::AI_BOT}.
 *
 * The result in {@see self::$verification} is
 * {@see AiVerificationResult::PASS} (confirmed to come from the operator it
 * names), {@see AiVerificationResult::FAIL} (the name is borrowed: the request
 * did not come from that operator) or {@see AiVerificationResult::NOT_ATTEMPTED}
 * with method {@see AiVerificationMethod::NONE} (it could not be confirmed;
 * the name is only the client's claim). The method names which check
 * confirmed it. `id`, `provider`, `purpose`, `runtime` and the verification values
 * are plain strings, so a value the API adds later still reads.
 *
 * Code compares {@see self::$id} with {@see AiAgentId} and {@see self::$provider}
 * with {@see AiProvider}; {@see self::$name} and {@see self::$providerName} are
 * display text, never compared. `id` names a claim, not a verified identity, so
 * a decision to let an agent in also checks that `verification->result` is
 * {@see AiVerificationResult::PASS}.
 */
final class AiAgent
{
    /**
     * @param null|string    $id           the agent identifier, such as `chatgpt-agent` or `gptbot`; see {@see AiAgentId}.
     *                                     Present exactly when `declared` is true
     * @param string         $name         the agent's label for display, such as `ChatGPT agent` or `Claude-User`
     * @param null|string    $provider     the identifier of the company that operates it, such as `openai` or `anthropic`;
     *                                     see {@see AiProvider}. Present exactly when `declared` is true
     * @param string         $providerName that company's label for display, such as `OpenAI` or `Anthropic`
     * @param string         $purpose      `training`, `search`, `user_fetch` or `agent`; see {@see AiPurpose}
     * @param string         $runtime      `provider_cloud`, `hosted_browser` or `user_device`; see {@see AiRuntime}
     * @param bool           $declared     true when the agent named itself
     * @param AiVerification $verification whether the claimed identity was confirmed, and by which check
     */
    public function __construct(
        public readonly ?string $id,
        public readonly string $name,
        public readonly ?string $provider,
        public readonly string $providerName,
        public readonly string $purpose,
        public readonly string $runtime,
        public readonly bool $declared,
        public readonly AiVerification $verification,
    ) {}

    /**
     * Builds the agent from an event's `ai` member, or null when there is none.
     *
     * @throws ApiException if the member is not an agent this SDK can read
     *
     * @internal
     */
    public static function fromMember(mixed $member): ?self
    {
        if (!is_array($member)) {
            return null;
        }

        /** @var array<string, mixed> $member */
        $verification = $member['verification'] ?? null;
        if (!is_array($verification)) {
            throw new ApiException(200, 'invalid_response', ['field' => 'ai.verification']);
        }

        /** @var array<string, mixed> $verification */
        return new self(
            id: Json::nullableString($member, 'id'),
            name: Json::string($member, 'name'),
            provider: Json::nullableString($member, 'provider'),
            providerName: Json::string($member, 'provider_name'),
            purpose: Json::string($member, 'purpose'),
            runtime: Json::string($member, 'runtime'),
            declared: true === ($member['declared'] ?? false),
            verification: new AiVerification(
                method: Json::string($verification, 'method'),
                result: Json::string($verification, 'result'),
            ),
        );
    }
}
