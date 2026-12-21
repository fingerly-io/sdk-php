<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * Which company operates an AI agent: `EventAi::$provider` and `AiAgent::$provider`, and the
 * `ai_provider` filter of `Events::list()`. Compare with these, never with
 * the agent's `providerName`, which is display text. The API can add values, so
 * keep a default branch.
 */
final class AiProvider
{
    /** OpenAI. */
    public const OPENAI = 'openai';

    /** Anthropic. */
    public const ANTHROPIC = 'anthropic';

    /** Google. */
    public const GOOGLE = 'google';

    /** Perplexity. */
    public const PERPLEXITY = 'perplexity';

    /** Meta. */
    public const META = 'meta';

    /** Amazon. */
    public const AMAZON = 'amazon';

    /** Mistral AI. */
    public const MISTRAL_AI = 'mistral-ai';

    /** DuckDuckGo. */
    public const DUCKDUCKGO = 'duckduckgo';

    /** ByteDance. */
    public const BYTEDANCE = 'bytedance';

    /** Common Crawl. */
    public const COMMON_CRAWL = 'common-crawl';

    /** You.com. */
    public const YOU_COM = 'you-com';

    /** Diffbot. */
    public const DIFFBOT = 'diffbot';

    /** Cohere. */
    public const COHERE = 'cohere';

    /** Timpi. */
    public const TIMPI = 'timpi';

    /** Webz.io. */
    public const WEBZ_IO = 'webz-io';

    /** ImageSift. */
    public const IMAGESIFT = 'imagesift';

    /** Allen Institute for AI. */
    public const ALLEN_INSTITUTE_FOR_AI = 'allen-institute-for-ai';

    /** Browserbase. */
    public const BROWSERBASE = 'browserbase';

    /** Anchor Browser. */
    public const ANCHOR_BROWSER = 'anchor-browser';

    /** Every provider identifier, in the order listed. */
    public const ALL = [
        self::OPENAI,
        self::ANTHROPIC,
        self::GOOGLE,
        self::PERPLEXITY,
        self::META,
        self::AMAZON,
        self::MISTRAL_AI,
        self::DUCKDUCKGO,
        self::BYTEDANCE,
        self::COMMON_CRAWL,
        self::YOU_COM,
        self::DIFFBOT,
        self::COHERE,
        self::TIMPI,
        self::WEBZ_IO,
        self::IMAGESIFT,
        self::ALLEN_INSTITUTE_FOR_AI,
        self::BROWSERBASE,
        self::ANCHOR_BROWSER,
    ];

    private function __construct() {}
}
