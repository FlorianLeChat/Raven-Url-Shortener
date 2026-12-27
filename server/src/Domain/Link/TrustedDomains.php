<?php

declare(strict_types=1);

namespace App\Domain\Link;

/**
 * Recognizes the addresses on a domain the administrator trusts (see LinkSettings::$trustedDomains): their links skip
 *  the warning page, and visitors can still report them. In the default list, a domain where anybody
 *  publishes a page, a form or a file, or whose customers have their own subdomain, stays out of the list, however known:
 *  `sites.google.com` or `forms.microsoft.com` would otherwise carry a phishing page past the warning.
 *
 * @author Florian Trayon
 */
final class TrustedDomains
{
    /**
     * Domains trusted on a new instance.
     *
     * @author Claude
     */
    public const array DEFAULT_DOMAINS = [
        'dailymotion.com',
        'youtube.com',
        'ecosia.org',
        'x.com',
        'facebook.com',
        'twitter.com',
        'twitch.tv',
        'vimeo.com',
        'spotify.com',
        'tiktok.com',
        'soundcloud.com',
        'instagram.com',
        'whatsapp.com',
        'apple.com',
        'amazon.com',
        'netflix.com',
        'paypal.com',
        'reddit.com',
        'stackoverflow.com',
        'wikipedia.org',
        'bing.com',
        'yahoo.com',
        'pinterest.com',
        'ebay.com',
        'airbnb.com',
        'uber.com',
        'lyft.com',
        'mozilla.org',
        'amd.com',
        'bbc.com',
        'cnn.com',
        'openai.com',
        'quora.com',
        'coursera.org',
        'edx.org',
        'udemy.com',
        'kickstarter.com',
        'deezer.com',
        'fiverr.com',
        'freelancer.com',
        'telegram.org',
        'protonmail.com',
        'ycombinator.com',
        'producthunt.com',
        'hackernews.com',
        'imdb.com',
        'rottentomatoes.com',
        'crunchbase.com',
        'indeed.com',
        'glassdoor.com'
    ];

    /**
     * Paths the trusted domains use to send their visitors to another site, such as `google.com/url?q=...` or
     *  `facebook.com/l.php?u=...`: compared without case and without a trailing slash.
     *
     * @author Claude
     */
    private const array REDIRECTOR_PATHS = ['/url', '/redirect', '/l.php', '/away', '/out', '/exit', '/ck/a'];

    /**
     * Another URL inside the path, the query or the fragment of a URL: a scheme, or `//` opening an address.
     *
     * @author Claude
     */
    private const string EMBEDDED_URL_PATTERN = '{https?:|//}i';

    /**
     * Tells whether the path of the URL is a redirector of a trusted domain.
     *
     * @author Claude
     */
    private static function isRedirector(string $url): bool
    {
        $path = strtolower(rtrim((string) parse_url($url, PHP_URL_PATH), '/'));

        return in_array($path, self::REDIRECTOR_PATHS, true);
    }

    /**
     * Tells whether the URL may lead somewhere else than its host: its path is a redirector of a trusted domain, or
     *  its path, query or fragment carries another URL, encoded once or twice.
     *
     * @author Claude
     */
    private static function isRedirection(string $url): bool
    {
        $rest = parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY) . '#' . parse_url($url, PHP_URL_FRAGMENT);
        $decoded = rawurldecode(rawurldecode($rest));

        return self::isRedirector($url) || preg_match(self::EMBEDDED_URL_PATTERN, $decoded) === 1;
    }

    /**
     * Tells whether the host of the URL is a trusted domain or one of its subdomains, ignoring `www.`.
     *
     * @param string[] $domains Trusted domains, in lowercase and without `www.`.
     *
     * @author Florian Trayon
     */
    private static function isOnDomain(string $url, array $domains): bool
    {
        $host = preg_replace('/^www\./i', '', (string) parse_url($url, PHP_URL_HOST));

        return array_any(
            $domains,
            static fn (string $domain): bool => $host === $domain || str_ends_with((string) $host, '.' . $domain)
        );
    }

    /**
     * Tells whether the redirections of a URL ended on a trusted domain. A page asking for the consent or the sign-in
     *  of the visitor often carries the address it goes back to, which refuses nothing here.
     *
     * @param string[] $domains Trusted domains, in lowercase and without `www.`.
     *
     * @author Claude
     */
    public static function isTrustedDestination(string $finalUrl, array $domains): bool
    {
        return !self::isRedirector($finalUrl) && self::isOnDomain($finalUrl, $domains);
    }

    /**
     * Tells whether the URL is on a trusted domain or one of its subdomains. A URL that may
     *  redirect elsewhere is never trusted, whatever its host: a trusted domain sending its visitors to any site
     *  would let a link skip the warning page on the way to that site.
     *
     * @param string[] $domains Trusted domains, in lowercase and without `www.`.
     *
     * @author Florian Trayon
     */
    public static function isTrusted(string $url, array $domains): bool
    {
        return !self::isRedirection($url) && self::isOnDomain($url, $domains);
    }
}
