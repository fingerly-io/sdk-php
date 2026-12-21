<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * The AI agent behind a visitor whose kind is {@see VisitorKind::AI_BOT}:
 * `EventVisitor::$ai`.
 *
 * The result in {@see self::$verification} is
 * {@see AiVerificationResult::PASS} (confirmed to come from the operator it
 * names), {@see AiVerificationResult::FAIL} (the name is borrowed: the request
 * did not come from that operator) or {@see AiVerificationResult::NOT_ATTEMPTED}
 * with method {@see AiVerificationMethod::NONE} (it could not be confirmed;
 * the name is only the client's claim). `id`, `provider`, `purpose`, `runtime`
 * and the verification values are plain strings, so a value the API adds later
 * still reads.
 *
 * Code compares {@see self::$id} with {@see AiAgentId} and {@see self::$provider}
 * with {@see AiProvider}; {@see self::$name} and {@see self::$providerName} are
 * display text, never compared. `id` names a claim, not a verified identity, so
 * a decision to let an agent in also checks that `verification->result` is
 * {@see AiVerificationResult::PASS}.
 */
final class EventAi
{
    /**
     * @param null|string    $id           the agent identifier, such as `chatgpt-agent`; see {@see AiAgentId}.
     *                                     Null when `declared` is false
     * @param string         $name         the agent's name as its operator writes it, for display
     * @param null|string    $provider     the identifier of the company behind it, such as `openai`; see
     *                                     {@see AiProvider}. Null when `declared` is false
     * @param string         $providerName that company's name as it writes it, for display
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
     * @param null|array<string, mixed> $member
     *
     * @throws ApiException if the member is not an agent this SDK can read
     *
     * @internal
     */
    public static function fromMember(?array $member, string $at): ?self
    {
        if (null === $member) {
            return null;
        }
        $verification = Json::requiredObject($member, 'verification', $at);
        $verificationAt = Json::path($at, 'verification');

        return new self(
            id: Json::requiredNullableString($member, 'id', $at),
            name: Json::requiredString($member, 'name', $at),
            provider: Json::requiredNullableString($member, 'provider', $at),
            providerName: Json::requiredString($member, 'provider_name', $at),
            purpose: Json::requiredString($member, 'purpose', $at),
            runtime: Json::requiredString($member, 'runtime', $at),
            declared: Json::requiredBool($member, 'declared', $at),
            verification: new AiVerification(
                method: Json::requiredString($verification, 'method', $verificationAt),
                result: Json::requiredString($verification, 'result', $verificationAt),
            ),
        );
    }
}
