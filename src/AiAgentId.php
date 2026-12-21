<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * Which AI agent an event names: `EventAi::$id` and `AiAgent::$id`, and the `ai_agent` filter of
 * `Events::list()`. Compare with these, never with the agent's `name`, which is
 * display text. An identifier names a claim, so a decision to let an agent in
 * also checks that its `verification->result` is
 * {@see AiVerificationResult::PASS}. The API can add values, so keep a default
 * branch.
 */
final class AiAgentId
{
    /** GPTBot, operated by {@see AiProvider::OPENAI}; collects content for training. */
    public const GPTBOT = 'gptbot';

    /** OAI-SearchBot, operated by {@see AiProvider::OPENAI}; indexes for search. */
    public const OAI_SEARCHBOT = 'oai-searchbot';

    /** ChatGPT-User, operated by {@see AiProvider::OPENAI}; reads a page a person asked for. */
    public const CHATGPT_USER = 'chatgpt-user';

    /** ChatGPT agent, operated by {@see AiProvider::OPENAI}; drives a browser for a person. */
    public const CHATGPT_AGENT = 'chatgpt-agent';

    /** Claude-Agent, operated by {@see AiProvider::ANTHROPIC}; drives a browser for a person. */
    public const CLAUDE_AGENT = 'claude-agent';

    /** Claude-User, operated by {@see AiProvider::ANTHROPIC}; reads a page a person asked for. */
    public const CLAUDE_USER = 'claude-user';

    /** Claude-SearchBot, operated by {@see AiProvider::ANTHROPIC}; indexes for search. */
    public const CLAUDE_SEARCHBOT = 'claude-searchbot';

    /** ClaudeBot, operated by {@see AiProvider::ANTHROPIC}; collects content for training. */
    public const CLAUDEBOT = 'claudebot';

    /** Claude-Web, operated by {@see AiProvider::ANTHROPIC}; a retired name some clients still send. */
    public const CLAUDE_WEB = 'claude-web';

    /** Anthropic-AI, operated by {@see AiProvider::ANTHROPIC}; a retired name some clients still send. */
    public const ANTHROPIC_AI = 'anthropic-ai';

    /** Google-Agent, operated by {@see AiProvider::GOOGLE}; drives a browser for a person. */
    public const GOOGLE_AGENT = 'google-agent';

    /** Google-NotebookLM, operated by {@see AiProvider::GOOGLE}; reads a page a person asked for. */
    public const GOOGLE_NOTEBOOKLM = 'google-notebooklm';

    /** Gemini-Deep-Research, operated by {@see AiProvider::GOOGLE}; reads a page a person asked for. */
    public const GEMINI_DEEP_RESEARCH = 'gemini-deep-research';

    /** Google-CloudVertexBot, operated by {@see AiProvider::GOOGLE}; indexes for search. */
    public const GOOGLE_CLOUDVERTEXBOT = 'google-cloudvertexbot';

    /** Perplexity-User, operated by {@see AiProvider::PERPLEXITY}; reads a page a person asked for. */
    public const PERPLEXITY_USER = 'perplexity-user';

    /** PerplexityBot, operated by {@see AiProvider::PERPLEXITY}; indexes for search. */
    public const PERPLEXITYBOT = 'perplexitybot';

    /** Meta-ExternalFetcher, operated by {@see AiProvider::META}; reads a page a person asked for. */
    public const META_EXTERNALFETCHER = 'meta-externalfetcher';

    /** Meta-ExternalAgent, operated by {@see AiProvider::META}; collects content for training. */
    public const META_EXTERNALAGENT = 'meta-externalagent';

    /** Meta-WebIndexer, operated by {@see AiProvider::META}; indexes for search. */
    public const META_WEBINDEXER = 'meta-webindexer';

    /** Amzn-User, operated by {@see AiProvider::AMAZON}; reads a page a person asked for. */
    public const AMZN_USER = 'amzn-user';

    /** Amzn-SearchBot, operated by {@see AiProvider::AMAZON}; indexes for search. */
    public const AMZN_SEARCHBOT = 'amzn-searchbot';

    /** Amazonbot, operated by {@see AiProvider::AMAZON}; collects content for training. */
    public const AMAZONBOT = 'amazonbot';

    /** MistralAI-User, operated by {@see AiProvider::MISTRAL_AI}; reads a page a person asked for. */
    public const MISTRALAI_USER = 'mistralai-user';

    /** DuckAssistBot, operated by {@see AiProvider::DUCKDUCKGO}; indexes for search. */
    public const DUCKASSISTBOT = 'duckassistbot';

    /** Bytespider, operated by {@see AiProvider::BYTEDANCE}; collects content for training. */
    public const BYTESPIDER = 'bytespider';

    /** CCBot, operated by {@see AiProvider::COMMON_CRAWL}; collects content for training. */
    public const CCBOT = 'ccbot';

    /** YouBot, operated by {@see AiProvider::YOU_COM}; indexes for search. */
    public const YOUBOT = 'youbot';

    /** Diffbot, operated by {@see AiProvider::DIFFBOT}; collects content for training. */
    public const DIFFBOT = 'diffbot';

    /** Cohere-AI, operated by {@see AiProvider::COHERE}; collects content for training. */
    public const COHERE_AI = 'cohere-ai';

    /** Timpibot, operated by {@see AiProvider::TIMPI}; collects content for training. */
    public const TIMPIBOT = 'timpibot';

    /** Omgili, operated by {@see AiProvider::WEBZ_IO}; collects content for training. */
    public const OMGILI = 'omgili';

    /** ImagesiftBot, operated by {@see AiProvider::IMAGESIFT}; collects content for training. */
    public const IMAGESIFTBOT = 'imagesiftbot';

    /** AI2Bot, operated by {@see AiProvider::ALLEN_INSTITUTE_FOR_AI}; collects content for training. */
    public const AI2BOT = 'ai2bot';

    /**
     * Browserbase, operated by {@see AiProvider::BROWSERBASE}; a cloud browser
     * an agent drives. The identifier names the platform, not the agent driving it.
     */
    public const BROWSERBASE = 'browserbase';

    /**
     * Anchor Browser, operated by {@see AiProvider::ANCHOR_BROWSER}; a cloud browser
     * an agent drives. The identifier names the platform, not the agent driving it.
     */
    public const ANCHOR_BROWSER = 'anchor-browser';

    /** Every agent identifier, in the order listed. */
    public const ALL = [
        self::GPTBOT,
        self::OAI_SEARCHBOT,
        self::CHATGPT_USER,
        self::CHATGPT_AGENT,
        self::CLAUDE_AGENT,
        self::CLAUDE_USER,
        self::CLAUDE_SEARCHBOT,
        self::CLAUDEBOT,
        self::CLAUDE_WEB,
        self::ANTHROPIC_AI,
        self::GOOGLE_AGENT,
        self::GOOGLE_NOTEBOOKLM,
        self::GEMINI_DEEP_RESEARCH,
        self::GOOGLE_CLOUDVERTEXBOT,
        self::PERPLEXITY_USER,
        self::PERPLEXITYBOT,
        self::META_EXTERNALFETCHER,
        self::META_EXTERNALAGENT,
        self::META_WEBINDEXER,
        self::AMZN_USER,
        self::AMZN_SEARCHBOT,
        self::AMAZONBOT,
        self::MISTRALAI_USER,
        self::DUCKASSISTBOT,
        self::BYTESPIDER,
        self::CCBOT,
        self::YOUBOT,
        self::DIFFBOT,
        self::COHERE_AI,
        self::TIMPIBOT,
        self::OMGILI,
        self::IMAGESIFTBOT,
        self::AI2BOT,
        self::BROWSERBASE,
        self::ANCHOR_BROWSER,
    ];

    private function __construct() {}
}
