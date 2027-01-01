<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Model\Preview;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Exception\LocalizedException;

/**
 * Signs the preview batches the admin sends to the storefront, and checks them on the storefront.
 *
 * The signature is an HMAC of the request body with a key derived from the deployment's encryption key, so only this
 * installation can create a valid request. A request is valid for a short time and only once (its nonce is remembered
 * until it expires).
 */
class RequestSigner
{
    public const HEADER = 'X-MageOS-PageBuilderWidget-Signature';
    public const LIFETIME = 60;
    private const CLOCK_SKEW = 30;
    private const NONCE_CACHE_PREFIX = 'mageos_pbw_preview_nonce_';

    /**
     * Constructor
     *
     * @param DeploymentConfig $deploymentConfig
     * @param CacheInterface $cache
     */
    public function __construct(
        private readonly DeploymentConfig $deploymentConfig,
        private readonly CacheInterface $cache
    ) {
    }

    /**
     * Builds the request body for a payload: the payload plus expiry and nonce, as JSON.
     *
     * @param array<string,mixed> $payload
     * @param int|null $now
     */
    public function createBody(array $payload, ?int $now = null): string
    {
        $payload['expires'] = ($now ?? time()) + self::LIFETIME;
        $payload['nonce'] = bin2hex(random_bytes(16));

        return (string)json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Signature of a request body
     *
     * @param string $body
     */
    public function sign(string $body): string
    {
        return hash_hmac('sha256', $body, $this->getKey());
    }

    /**
     * Checks signature, expiry and nonce of a request body and returns its payload.
     *
     * @param string $body
     * @param string $signature
     * @param int|null $now
     * @return array<string, mixed>
     * @throws LocalizedException when the request is not valid
     */
    public function verify(string $body, string $signature, ?int $now = null): array
    {
        $now ??= time();
        if ($signature === '' || !hash_equals($this->sign($body), $signature)) {
            throw new LocalizedException(__('Invalid signature.'));
        }
        $payload = json_decode($body, true);
        if (!is_array($payload) || !isset($payload['expires'], $payload['nonce'])) {
            throw new LocalizedException(__('Invalid request.'));
        }
        $expires = (int)$payload['expires'];
        if ($expires < $now || $expires > $now + self::LIFETIME + self::CLOCK_SKEW) {
            throw new LocalizedException(__('The request has expired.'));
        }
        $nonce = (string)$payload['nonce'];
        if (!preg_match('/^[a-f0-9]{32}$/', $nonce)) {
            throw new LocalizedException(__('Invalid request.'));
        }
        $nonceKey = self::NONCE_CACHE_PREFIX . $nonce;
        // the cache gives false for an unknown key (its interface says string)
        if ((string)$this->cache->load($nonceKey) !== '') {
            throw new LocalizedException(__('The request was already used.'));
        }
        $this->cache->save('1', $nonceKey, [], self::LIFETIME + self::CLOCK_SKEW);

        return $payload;
    }

    /**
     * A key for this purpose only, derived from the newest encryption key of the deployment.
     */
    private function getKey(): string
    {
        $keys = preg_split('/\s+/', trim((string)$this->deploymentConfig->get('crypt/key'))) ?: [];
        $key = (string)end($keys);
        if ($key === '') {
            throw new LocalizedException(__('The deployment has no encryption key.'));
        }

        return hash_hmac('sha256', 'mageos_pagebuilderwidget_preview', $key);
    }
}
