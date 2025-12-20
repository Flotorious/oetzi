<?php

namespace App\MessageHandler;

use App\Message\FetchEnergyFeedMessage;
use App\Service\EnergyDataFetcher;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class FetchEnergyFeedMessageHandler
{
    public function __construct(private EnergyDataFetcher $fetcher) {}

    public function __invoke(FetchEnergyFeedMessage $message): void
    {
        $this->fetcher->fetchAll();
    }
}