<?php

namespace Osiset\ShopifyApp\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Osiset\ShopifyApp\Contracts\Queries\Shop as IShopQuery;
use Osiset\ShopifyApp\Exceptions\InvalidShopDomainException;
use Osiset\ShopifyApp\Objects\Values\ShopDomain;
use Osiset\ShopifyApp\Util;

/**
 * Responsibility for protection against clickjacking
 */
class IframeProtection
{
    /**
     * The shop querier.
     *
     * @var IShopQuery
     */
    protected $shopQuery;

    /**
     * Constructor.
     *
     * @param IShopQuery  $shopQuery The shop querier.
     *
     * @return void
     */
    public function __construct(
        IShopQuery $shopQuery
    ) {
        $this->shopQuery = $shopQuery;
    }

    /**
     * Set frame-ancestors header
     *
     * @param Request  $request The request object.
     * @param \Closure $next    The next action.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $ancestors = Util::getShopifyConfig('iframe_ancestors');

        $domain = $this->shopName($request) ?: '*.myshopify.com';

        $iframeAncestors = "frame-ancestors https://$domain https://admin.shopify.com";

        if (!blank($ancestors)) {
            $iframeAncestors .= ' '.$ancestors;
        }

        $response->headers->set(
            'Content-Security-Policy',
            $this->mergeFrameAncestors($response->headers->get('Content-Security-Policy'), $iframeAncestors)
        );

        return $response;
    }

    /**
     * The installed shop's domain for the frame-ancestors directive, or null.
     * Only the domain string is cached, never the model (it holds the access token),
     * and only for valid shop domains, so random ?shop= values add nothing to the cache.
     * Each shop has its own cache key: a request with no shop never gets another shop's entry.
     *
     * @param Request $request The request object.
     *
     * @return string|null
     */
    protected function shopName(Request $request): ?string
    {
        try {
            $shopDomain = ShopDomain::fromRequest($request);
        } catch (InvalidShopDomainException $e) {
            return null;
        }

        if ($shopDomain->isNull()) {
            return null;
        }

        $name = Cache::remember(
            'frame-ancestors-domain_'.$shopDomain->toNative(),
            now()->addMinutes(20),
            function () use ($shopDomain): string {
                $model = $this->shopQuery->getByDomain($shopDomain);

                // An empty string is cached for unknown shops, so they are not looked up again
                return $model ? (string) $model->name : '';
            }
        );

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * Put the frame-ancestors directive into an existing policy, keeping its other directives.
     *
     * @param string|null $policy          The existing Content-Security-Policy header.
     * @param string      $frameAncestors  The frame-ancestors directive to set.
     *
     * @return string
     */
    protected function mergeFrameAncestors(?string $policy, string $frameAncestors): string
    {
        if (blank($policy)) {
            return $frameAncestors;
        }

        $directives = array_filter(
            array_map('trim', explode(';', $policy)),
            function (string $directive): bool {
                return $directive !== '' && ! preg_match('/^frame-ancestors(\s|$)/i', $directive);
            }
        );
        $directives[] = $frameAncestors;

        return implode('; ', $directives);
    }
}
