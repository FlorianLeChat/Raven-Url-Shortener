<?php

declare(strict_types=1);

namespace App\Domain\Link;

/**
 * Names the site a target URL belongs to, so the links leading to one site can be counted together (see SiteLinkCap).
 *  A site is the domain somebody owns, whatever its subdomains: `a.example.com` and `b.example.com` are one site.
 *  Under a host shared by many people, it is the part one of them holds.
 *
 * @author Claude
 */
final class TargetSite
{
    /**
     * Domains giving each customer a subdomain: `someone.github.io` is a site of its own.
     *
     * @author Claude
     */
    private const array SUBDOMAIN_HOSTS = [
        'amazonaws.com', 'azurewebsites.net', 'blogspot.com', 'cloudfront.net', 'firebaseapp.com', 'fly.dev', 'free.fr',
        'github.io', 'gitlab.io', 'herokuapp.com', 'myshopify.com', 'netlify.app', 'notion.site', 'onrender.com',
        'pages.dev', 'sharepoint.com', 'substack.com', 'tumblr.com', 'vercel.app', 'web.app', 'webflow.io', 'weebly.com',
        'wixsite.com', 'wordpress.com', 'workers.dev', 'zendesk.com'
    ];

    /**
     * Domains where anybody publishes under a path: each page of `docs.google.com` is a site of its own.
     *
     * @author Claude
     */
    private const array PATH_HOSTS = [
        'adobe.com', 'asana.com', 'behance.net', 'canva.com', 'dropbox.com', 'figma.com', 'github.com', 'gitlab.com',
        'google.com', 'icloud.com', 'linkedin.com', 'live.com', 'medium.com', 'microsoft.com', 'notion.so', 'office.com',
        'salesforce.com', 'slack.com', 'trello.com', 'wetransfer.com', 'zoom.us'
    ];

    /**
     * Public suffix of two labels, such as `co.uk`, `com.br` or `gouv.fr`: the domain somebody owns has one label more.
     *
     * @author Claude
     */
    private const string PUBLIC_SUFFIX_PATTERN = '/^(ac|asso|co|com|edu|gob|gouv|gov|net|org)\.[a-z]{2}$/';

    /**
     * Keeps the last labels of the host.
     *
     * @author Claude
     */
    private static function lastLabels(string $host, int $count): string
    {
        return implode('.', array_slice(explode('.', $host), -$count));
    }

    /**
     * Names the site of the URL. An IP address is its own site.
     *
     * @author Claude
     */
    public static function fromUrl(string $url): string
    {
        $host = strtolower(rtrim((string) parse_url($url, PHP_URL_HOST), '.'));

        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return $host;
        }

        $domain = self::lastLabels($host, 2);

        if (in_array($domain, self::PATH_HOSTS, true)) {
            return $host . rtrim((string) parse_url($url, PHP_URL_PATH), '/');
        }

        if (in_array($domain, self::SUBDOMAIN_HOSTS, true)) {
            return $host;
        }

        return preg_match(self::PUBLIC_SUFFIX_PATTERN, $domain) === 1 ? self::lastLabels($host, 3) : $domain;
    }
}
