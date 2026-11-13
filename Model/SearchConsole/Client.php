<?php
/**
 * SMCstylus_SeoLite – Google Search Console client (Search Analytics).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\SearchConsole;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Client\CurlFactory;
use SMCstylus\MainCore\Model\Google\ServiceAccountKey;
use SMCstylus\MainCore\Model\Google\ServiceAccountToken;

/**
 * searchAnalytics.query (POST https://www.googleapis.com/webmasters/v3/sites/{siteUrl}/searchAnalytics/query, scope
 * webmasters.readonly; checked in Google's reference 2026-11-13). Pages with startRow in steps of rowLimit (max 25000)
 * until a short page. The key is MainCore's (Main Core > Google, shared by every SMCstylus module). A fresh Curl per request, so the Authorization header never reaches a shared client. Errors carry
 * fixed texts only: no URL, token, key or Google message.
 */
class Client
{
    public const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';
    public const ENDPOINT = 'https://www.googleapis.com/webmasters/v3/sites/%s/searchAnalytics/query';
    public const ROW_LIMIT = 25000;
    /** ponytail: at most 4 pages (100k rows) per call; a bigger site loses its least clicked rows. */
    public const MAX_PAGES = 4;

    public function __construct(
        private readonly ServiceAccountKey $key,
        private readonly ServiceAccountToken $token,
        private readonly CurlFactory $curlFactory
    ) {
    }

    /**
     * @param string $siteUrl property: https://host/ or sc-domain:host
     * @param array $body request body without rowLimit/startRow (startDate, endDate, dimensions, type)
     * @param int $rowLimit rows per request (1 to 25000)
     * @param int $maxPages requests at most (1 = no paging, e.g. a connection test)
     * @return list<array{keys:list<string>,clicks:float,impressions:float,ctr:float,position:float}>
     * @throws LocalizedException fixed texts only
     */
    public function query(string $siteUrl, array $body, int $rowLimit = self::ROW_LIMIT, int $maxPages = self::MAX_PAGES): array
    {
        $credentials = $this->key->credentials();
        if ($credentials === null) {
            throw new LocalizedException(__('The Google service account key is missing or not valid (Main Core > Google).'));
        }
        $token = $this->token->get($credentials, self::SCOPE);
        $url = sprintf(self::ENDPOINT, rawurlencode($siteUrl));
        $rowLimit = max(1, min($rowLimit, self::ROW_LIMIT));
        $out = [];
        for ($page = 0; $page < max(1, min($maxPages, self::MAX_PAGES)); $page++) {
            $rows = $this->post($url, $token, $body + ['rowLimit' => $rowLimit, 'startRow' => $page * $rowLimit]);
            array_push($out, ...$rows);
            if (count($rows) < $rowLimit) {
                break;
            }
        }
        return $out;
    }

    /**
     * @param string $url
     * @param string $token
     * @param array $body
     * @return list<array{keys:list<string>,clicks:float,impressions:float,ctr:float,position:float}>
     * @throws LocalizedException
     */
    private function post(string $url, string $token, array $body): array
    {
        try {
            $curl = $this->curlFactory->create();
            $curl->setTimeout(30);
            $curl->setOption(CURLOPT_CONNECTTIMEOUT, 8);
            $curl->setHeaders(['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json']);
            $curl->post($url, (string)json_encode($body, JSON_UNESCAPED_SLASHES));
            $status = (int)$curl->getStatus();
            $answer = (string)$curl->getBody();
        } catch (\Throwable) {
            throw new LocalizedException(__('Search Console could not be reached.'));
        }
        if ($status === 403) {
            throw new LocalizedException(__('Search Console refused access (HTTP 403): add the service account as a user of the property and enable the Search Console API.'));
        }
        if ($status !== 200) {
            throw new LocalizedException(__('Search Console answered HTTP %1.', $status));
        }
        $data = json_decode($answer, true);
        if (!is_array($data)) {
            throw new LocalizedException(__('Search Console sent an answer that could not be read.'));
        }
        $rows = [];
        foreach (is_array($data['rows'] ?? null) ? $data['rows'] : [] as $row) {
            if (!is_array($row) || !is_array($row['keys'] ?? null)) {
                continue;
            }
            $rows[] = [
                'keys' => array_map('strval', array_values($row['keys'])),
                'clicks' => (float)($row['clicks'] ?? 0),
                'impressions' => (float)($row['impressions'] ?? 0),
                'ctr' => (float)($row['ctr'] ?? 0),
                'position' => (float)($row['position'] ?? 0),
            ];
        }
        return $rows;
    }
}
