<?php

declare(strict_types=1);

namespace App\Services\Alerts;

use App\Contracts\Alerts\DigestChannel;
use App\Enums\AlertChannel;

/** The registered delivery channels, looked up by the rule's channel value. */
final readonly class DigestChannels
{
    /** @var array<string, DigestChannel> */
    private array $channels;

    /** @param iterable<DigestChannel> $channels */
    public function __construct(iterable $channels)
    {
        $map = [];
        foreach ($channels as $channel) {
            $map[$channel->channel()->value] = $channel;
        }
        $this->channels = $map;
    }

    public function for(AlertChannel $channel): ?DigestChannel
    {
        return $this->channels[$channel->value] ?? null;
    }
}
