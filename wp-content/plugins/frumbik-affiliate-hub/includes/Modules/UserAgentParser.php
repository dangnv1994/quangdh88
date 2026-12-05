<?php
namespace Frumbik\AffiliateHub\Modules;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Lightweight User-Agent Parser
 *
 * Detects browser, OS, device type and bots (with bot names) without
 * external dependencies. Focused on performance and essential analytics data.
 */
class UserAgentParser {

    /**
     * Browser detection patterns.
     *
     * Order matters: more specific tokens first. Opera/Samsung/iOS variants
     * MUST be checked before Chrome because their UA strings also contain
     * "Chrome/".
     */
    private $browsers = [
        'Edge' => '/Edg\/([0-9\.]+)/',  // New Chromium-based Edge
        'Edge Legacy' => '/Edge\/([0-9\.]+)/',  // Old Edge
        'Edge iOS' => '/EdgiOS\/([0-9\.]+)/',
        'Opera' => '/(?:OPR|Opera)\/([0-9\.]+)/',
        'Samsung Internet' => '/SamsungBrowser\/([0-9\.]+)/',
        'Chrome iOS' => '/CriOS\/([0-9\.]+)/',
        'Firefox iOS' => '/FxiOS\/([0-9\.]+)/',
        'Chrome' => '/Chrome\/([0-9\.]+)/',
        'Firefox' => '/Firefox\/([0-9\.]+)/',
        // Real Safari UA has "Version/17.x ... Safari/605.x" (Version BEFORE Safari).
        'Safari' => '/Version\/([0-9\.]+).*Safari\//',
        'Internet Explorer' => '/MSIE ([0-9\.]+)/',
        'Internet Explorer 11' => '/Trident\/.*rv:([0-9\.]+)/'
    ];

    /**
     * Operating system detection patterns.
     *
     * Note: since the User-Agent freeze, Windows 11 also reports
     * "Windows NT 10.0" — it is indistinguishable from Windows 10 by UA
     * string alone (Client Hints are needed), hence the honest combined label.
     */
    private $operating_systems = [
        'Windows 10/11' => '/Windows NT 10\.0/',
        'Windows 8.1' => '/Windows NT 6\.3/',
        'Windows 8' => '/Windows NT 6\.2/',
        'Windows 7' => '/Windows NT 6\.1/',
        'Windows Vista' => '/Windows NT 6\.0/',
        'Windows XP' => '/Windows NT 5\.1/',
        'macOS' => '/Mac OS X ([0-9_\.]+)/',
        'iOS' => '/(?:iPhone|iPad).*OS ([0-9_\.]+)/',
        'Android' => '/Android ([0-9\.]+)/',
        'Chrome OS' => '/CrOS/',
        'Ubuntu' => '/Ubuntu/',
        'Linux' => '/Linux/'
    ];

    /**
     * Device type detection patterns (bots handled separately by detect_bot()).
     */
    private $devices = [
        'Mobile' => '/Mobile|Android|iPhone|iPod|BlackBerry|Opera Mini/',
        'Tablet' => '/iPad|Android.*Tablet|Kindle|Silk/'
    ];

    /**
     * Social media in-app browsers — real users, never bots.
     * Checked BEFORE bot patterns to avoid the historical false positives
     * ("Twitter for iPhone" flagged as Bot by the old facebook|twitter|linkedin
     * pattern).
     */
    private $social_apps = [
        'Facebook App'  => '/FBAV\/|FB_IAB|FBAN\/|FBIOS/',
        'Instagram App' => '/Instagram[\s\/]/',
        'Twitter App'   => '/Twitter for iPhone|TwitterAndroid/',
        'LinkedIn App'  => '/LinkedInApp/',
        'TikTok App'    => '/musical_ly|BytedanceWebview|Trill/',
        'Snapchat App'  => '/Snapchat/',
    ];

    /**
     * Known crawlers: display name => UA pattern (optional version in group 1).
     * Ordered roughly by real-world frequency; matching stops at first hit.
     */
    private $known_bots = [
        'Googlebot'         => '/Googlebot(?:-Image|-News|-Video|-Mobile)?\/?([0-9.]+)?/i',
        'Google AdsBot'     => '/AdsBot-Google|Mediapartners-Google|APIs-Google/i',
        'Google Inspection' => '/Google-InspectionTool|Storebot-Google/i',
        'Bingbot'           => '/bingbot\/([0-9.]+)|BingPreview/i',
        'Baiduspider'       => '/Baiduspider[\w-]*\/?([0-9.]+)?/i',
        'SeznamBot'         => '/SeznamBot\/?([0-9.]+)?/i',
        'YandexBot'         => '/Yandex(?:Bot|Images|Metrika|Mobile)/i',
        'DuckDuckBot'       => '/DuckDuck(?:Bot|Go-Favicons)|DuckAssistBot/i',
        'Applebot'          => '/Applebot\/?([0-9.]+)?/i',
        'SemrushBot'        => '/SemrushBot/i',
        'AhrefsBot'         => '/AhrefsBot/i',
        'DotBot'            => '/DotBot/i',
        'MJ12bot'           => '/MJ12bot/i',
        'PetalBot'          => '/PetalBot/i',
        'GPTBot'            => '/GPTBot/i',
        'OpenAI Searchbot'  => '/OAI-SearchBot|ChatGPT-User/i',
        'ClaudeBot'         => '/ClaudeBot|Claude-Web|Claude-User|Claude-SearchBot|anthropic-ai/i',
        'PerplexityBot'     => '/PerplexityBot|Perplexity-User/i',
        'Bytespider'        => '/Bytespider/i',
        'CCBot'             => '/CCBot/i',
        'Amazonbot'         => '/Amazonbot/i',
        'Meta Crawler'      => '/facebookexternalhit|meta-externalagent|meta-externalfetcher|facebookcatalog|FacebookBot/i',
        'Twitterbot'        => '/Twitterbot/i',
        'LinkedInBot'       => '/LinkedInBot/i',
        'Pinterestbot'      => '/Pinterest(?:bot)?\//i',
        'TelegramBot'       => '/TelegramBot/i',
        'WhatsApp Preview'  => '/WhatsApp\//i',
        'Discordbot'        => '/Discordbot/i',
        'Slackbot'          => '/Slack(?:bot|-ImgProxy)/i',
        'UptimeRobot'       => '/UptimeRobot/i',
        'Pingdom'           => '/Pingdom/i',
        'Headless Chrome'   => '/Chrome-Lighthouse|HeadlessChrome/i',
        'curl'              => '/^curl\/([0-9.]+)/i',
        'Wget'              => '/^Wget\/([0-9.]+)/i',
        'Python Client'     => '/python-requests|Python-urllib|aiohttp/i',
        'Go HTTP Client'    => '/Go-http-client/i',
        'Java Client'       => '/^Java\/|okhttp/i',
        'Node Client'       => '/axios\/|node-fetch|undici/i',
        'Scrapy'            => '/Scrapy/i',
    ];

    /**
     * Device brands whose names would falsely match the generic "*bot" suffix
     * (e.g. Cubot phones).
     */
    private $bot_exclusions = '/cubot/i';

    /**
     * Detect whether the User-Agent belongs to a bot/crawler and extract its name.
     *
     * @param string $user_agent Raw User-Agent string.
     * @return array{is_bot:bool,bot_name:string,bot_version:string}
     */
    public function detect_bot( $user_agent ) {
        $user_agent = (string) $user_agent;

        if ( '' === trim( $user_agent ) ) {
            // Regular browsers always send a UA — an empty one is a script.
            return [ 'is_bot' => true, 'bot_name' => 'No User-Agent', 'bot_version' => '' ];
        }

        // 1) Social in-app browsers are real users — never classify as bot.
        foreach ( $this->social_apps as $pattern ) {
            if ( preg_match( $pattern, $user_agent ) ) {
                return [ 'is_bot' => false, 'bot_name' => '', 'bot_version' => '' ];
            }
        }

        // 2) Known crawlers (with display names).
        foreach ( $this->known_bots as $name => $pattern ) {
            if ( preg_match( $pattern, $user_agent, $m ) ) {
                return [
                    'is_bot'      => true,
                    'bot_name'    => $name,
                    'bot_version' => $m[1] ?? '',
                ];
            }
        }

        // 3) Generic crawler keywords (no facebook/twitter/linkedin — those are
        //    covered explicitly above) + the common "<name>bot" suffix.
        if ( ! preg_match( $this->bot_exclusions, $user_agent )
            && preg_match( '/(?:^|[\s;\/_()-])(?:bot|crawler|spider|scraper|slurp)(?:$|[\s;\/_().,-])|[a-z0-9_.-]{2,}bot\b/i', $user_agent ) ) {

            // Try to extract a readable name: token ending in bot/crawler/spider/scraper.
            if ( preg_match( '/([a-z0-9_.-]{2,40}(?:bot|crawler|spider|scraper))/i', $user_agent, $m ) ) {
                return [ 'is_bot' => true, 'bot_name' => ucfirst( $m[1] ), 'bot_version' => '' ];
            }

            return [ 'is_bot' => true, 'bot_name' => 'Generic Bot', 'bot_version' => '' ];
        }

        return [ 'is_bot' => false, 'bot_name' => '', 'bot_version' => '' ];
    }

    /**
     * Parse user agent string
     *
     * @param string $user_agent
     * @return array
     */
    public function parse($user_agent = '') {
        if (empty($user_agent)) {
            $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        }

        $bot = $this->detect_bot( $user_agent );
        if ( $bot['is_bot'] ) {
            return [
                // Show the bot name where the dashboard displays the browser —
                // "SeznamBot" instead of "Unknown", "Googlebot" instead of the
                // fake "Chrome 150.0.7871.128" from Googlebot smartphone UA.
                'browser' => $bot['bot_name'],
                'browser_version' => $bot['bot_version'],
                // Bots fake their OS tokens (e.g. "Android 6.0.1") — don't report them.
                'os' => '',
                'os_version' => '',
                'device_type' => 'Bot',
                'is_bot' => true,
                'bot_name' => $bot['bot_name'],
                'raw_user_agent' => $user_agent
            ];
        }

        return [
            'browser' => $this->detect_browser($user_agent),
            'browser_version' => $this->detect_browser_version($user_agent),
            'os' => $this->detect_os($user_agent),
            'os_version' => $this->detect_os_version($user_agent),
            'device_type' => $this->detect_device_type($user_agent),
            'is_bot' => false,
            'bot_name' => '',
            'raw_user_agent' => $user_agent
        ];
    }

    /**
     * Detect browser name
     *
     * @param string $user_agent
     * @return string
     */
    private function detect_browser($user_agent) {
        // Special case for Internet Explorer 11
        if (strpos($user_agent, 'Trident/') !== false && strpos($user_agent, 'rv:') !== false) {
            return 'Internet Explorer';
        }

        // Check other browsers
        foreach ($this->browsers as $browser => $pattern) {
            if (preg_match($pattern, $user_agent)) {
                return $browser === 'Internet Explorer 11' ? 'Internet Explorer' : $browser;
            }
        }

        return 'Unknown';
    }

    /**
     * Detect browser version
     *
     * @param string $user_agent
     * @return string
     */
    private function detect_browser_version($user_agent) {
        // Special case for Internet Explorer 11
        if (strpos($user_agent, 'Trident/') !== false && preg_match('/rv:([0-9\.]+)/', $user_agent, $matches)) {
            return $matches[1];
        }

        // Check other browsers
        foreach ($this->browsers as $browser => $pattern) {
            if (preg_match($pattern, $user_agent, $matches)) {
                return $this->normalize_frozen_version( $matches[1] ?? '' );
            }
        }

        return '';
    }

    /**
     * Collapse frozen User-Agent versions ("150.0.0.0") to the major version.
     * Chromium freezes minor/build/patch at 0.0.0 — the long form only
     * pretends to be precise.
     *
     * @param string $version
     * @return string
     */
    private function normalize_frozen_version( $version ) {
        if ( preg_match( '/^(\d+)\.0\.0\.0$/', $version, $m ) ) {
            return $m[1];
        }

        return $version;
    }

    /**
     * Detect operating system
     *
     * @param string $user_agent
     * @return string
     */
    private function detect_os($user_agent) {
        foreach ($this->operating_systems as $os => $pattern) {
            if (preg_match($pattern, $user_agent)) {
                return $os;
            }
        }

        return 'Unknown';
    }

    /**
     * Detect operating system version
     *
     * @param string $user_agent
     * @return string
     */
    private function detect_os_version($user_agent) {
        // macOS version
        if (preg_match('/Mac OS X ([0-9_\.]+)/', $user_agent, $matches)) {
            return str_replace('_', '.', $matches[1]);
        }

        // iOS version
        if (preg_match('/(?:iPhone|iPad).*OS ([0-9_\.]+)/', $user_agent, $matches)) {
            return str_replace('_', '.', $matches[1]);
        }

        // Android version
        if (preg_match('/Android ([0-9\.]+)/', $user_agent, $matches)) {
            return $matches[1];
        }

        // Windows versions are detected by OS name patterns
        return '';
    }

    /**
     * Detect device type
     *
     * @param string $user_agent
     * @return string
     */
    private function detect_device_type($user_agent) {
        // Check for bot first
        if ($this->is_bot($user_agent)) {
            return 'Bot';
        }

        // Check for tablet (before mobile, as some tablets contain "Mobile")
        if (preg_match($this->devices['Tablet'], $user_agent)) {
            return 'Tablet';
        }

        // Check for mobile
        if (preg_match($this->devices['Mobile'], $user_agent)) {
            return 'Mobile';
        }

        return 'Desktop';
    }

    /**
     * Check if user agent is a bot/crawler
     *
     * @param string $user_agent
     * @return bool
     */
    private function is_bot($user_agent) {
        return $this->detect_bot( $user_agent )['is_bot'];
    }

    /**
     * Get browser statistics for analytics
     *
     * @param array $user_agents Array of user agent strings
     * @return array
     */
    public function get_browser_stats($user_agents) {
        $browser_counts = [];
        $os_counts = [];
        $device_counts = [];

        foreach ($user_agents as $ua) {
            $parsed = $this->parse($ua);

            // Count browsers
            $browser = $parsed['browser'];
            $browser_counts[$browser] = ($browser_counts[$browser] ?? 0) + 1;

            // Count operating systems
            $os = $parsed['os'];
            $os_counts[$os] = ($os_counts[$os] ?? 0) + 1;

            // Count device types
            $device = $parsed['device_type'];
            $device_counts[$device] = ($device_counts[$device] ?? 0) + 1;
        }

        // Sort by count descending
        arsort($browser_counts);
        arsort($os_counts);
        arsort($device_counts);

        return [
            'browsers' => $browser_counts,
            'operating_systems' => $os_counts,
            'device_types' => $device_counts,
            'total_parsed' => count($user_agents)
        ];
    }

    /**
     * Get simplified browser name for grouping
     *
     * @param string $browser_name
     * @return string
     */
    public function get_browser_family($browser_name) {
        $families = [
            'Chrome' => 'Chrome',
            'Chrome iOS' => 'Chrome',
            'Firefox' => 'Firefox',
            'Firefox iOS' => 'Firefox',
            'Safari' => 'Safari',
            'Edge' => 'Edge',
            'Edge Legacy' => 'Edge',
            'Edge iOS' => 'Edge',
            'Opera' => 'Opera',
            'Samsung Internet' => 'Samsung Internet',
            'Internet Explorer' => 'Internet Explorer'
        ];

        return $families[$browser_name] ?? 'Other';
    }

    /**
     * Get simplified OS name for grouping
     *
     * @param string $os_name
     * @return string
     */
    public function get_os_family($os_name) {
        if (strpos($os_name, 'Windows') !== false) {
            return 'Windows';
        }

        if ($os_name === 'macOS') {
            return 'macOS';
        }

        if ($os_name === 'iOS') {
            return 'iOS';
        }

        if (strpos($os_name, 'Android') !== false) {
            return 'Android';
        }

        if (strpos($os_name, 'Linux') !== false || strpos($os_name, 'Ubuntu') !== false) {
            return 'Linux';
        }

        return 'Other';
    }
}
