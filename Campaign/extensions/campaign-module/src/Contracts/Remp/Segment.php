<?php

namespace Remp\CampaignModule\Contracts\Remp;

use Remp\CampaignModule\CampaignSegment;
use Remp\CampaignModule\Contracts\SegmentContract;
use Remp\CampaignModule\Contracts\SegmentException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\HandlerStack;
use Illuminate\Support\Collection;

class Segment implements SegmentContract
{
    const PROVIDER_ALIAS = 'remp_segment';

    const ENDPOINT_LIST = 'segments';

    const ENDPOINT_USERS_CHECK = 'segments/%s/users/check/%s';

    const ENDPOINT_BROWSERS_CHECK = 'segments/%s/browsers/check/%s';

    const ENDPOINT_USERS = 'segments/%s/users';

    private ?Client $client = null;

    public function __construct(
        private readonly string $baseUrl,
        private readonly int $timeout,
        private readonly ?HandlerStack $handler = null,
    ) {
    }

    /**
     * Client is created on the first HTTP request. Showtime often doesn't evaluate any segment of this provider.
     */
    private function client(): Client
    {
        return $this->client ??= new Client([
            'base_uri' => $this->baseUrl,
            'timeout' => $this->timeout,
            'connect_timeout' => 1,
            'handler' => $this->handler,
        ]);
    }

    public function provider(): string
    {
        return static::PROVIDER_ALIAS;
    }

    /**
     * @return Collection
     * @throws SegmentException
     */
    public function list(): Collection
    {
        try {
            $response = $this->client()->get(self::ENDPOINT_LIST);
        } catch (ConnectException $e) {
            throw new SegmentException("Could not connect to Segment:List endpoint: {$e->getMessage()}");
        }

        $list = json_decode($response->getBody());
        $campaignSegments = [];
        foreach ($list as $item) {
            $cs = new CampaignSegment();
            $cs->name = $item->name;
            $cs->provider = self::PROVIDER_ALIAS;
            $cs->code = $item->code;
            $cs->group = $item->group;
            $campaignSegments[] = $cs;
        }
        $collection = collect($campaignSegments);
        return $collection;
    }

    /**
     * @param CampaignSegment $campaignSegment
     * @param $userId
     * @return bool
     * @throws SegmentException
     */
    public function checkUser(CampaignSegment $campaignSegment, string $userId): bool
    {
        return $this->check($campaignSegment, self::ENDPOINT_USERS_CHECK, $userId);
    }

    /**
     * @param CampaignSegment $campaignSegment
     * @param string $browserId
     * @return bool
     * @throws SegmentException
     */
    public function checkBrowser(CampaignSegment $campaignSegment, string $browserId): bool
    {
        return $this->check($campaignSegment, self::ENDPOINT_BROWSERS_CHECK, $browserId);
    }

    /**
     * @param CampaignSegment $campaignSegment
     * @param string $endpoint
     * @param string $checkedId
     *
     * @return mixed
     * @throws SegmentException
     */
    private function check(CampaignSegment $campaignSegment, $endpoint, $checkedId)
    {
        try {
            $params = [];
            $cso = $campaignSegment->getOverrides();
            if ($cso) {
                $params['fields'] = json_encode($cso);
            }
            $response = $this->client()->get(sprintf(
                $endpoint,
                self::encode($campaignSegment->code),
                self::encode($checkedId),
            ), [
                'query' => $params,
            ]);
        } catch (ConnectException $e) {
//            Log::warning("Could not connect to Segment:Check endpoint: {$e->getMessage()}");
            return false;
        }

        $result = json_decode($response->getBody());
        return $result->check;
    }

    /**
     * @param CampaignSegment $campaignSegment
     * @return Collection
     * @throws SegmentException
     */
    public function users(CampaignSegment $campaignSegment): Collection
    {
        try {
            $response = $this->client()->get(sprintf(self::ENDPOINT_USERS, self::encode($campaignSegment->code)), [
                'query' => [
                    'fields' => json_encode($campaignSegment->getOverrides())
                ],
            ]);
        } catch (ConnectException $e) {
            throw new SegmentException("Could not connect to Segment:Users endpoint: {$e->getMessage()}");
        }

        $list = json_decode($response->getBody());
        $collection = collect($list);
        return $collection;
    }

    public function cacheEnabled(CampaignSegment $campaignSegment): bool
    {
        return false;
    }

    public function addUserToCache(CampaignSegment $campaignSegment, string $userId): bool
    {
        return false;
    }

    public function removeUserFromCache(CampaignSegment $campaignSegment, string $userId): bool
    {
        return false;
    }

    // encode values to prevent unwanted API path change
    private static function encode(string $value): string
    {
        return str_replace('.', '%2E', rawurlencode($value));
    }
}
