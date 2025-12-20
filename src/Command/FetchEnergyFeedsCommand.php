<?php

namespace App\Command;

use App\Service\EnergyDataFetcher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:fetch-energy-feeds')]
class FetchEnergyFeedsCommand extends Command
{
    public function __construct(private EnergyDataFetcher $fetcher) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->fetcher->fetchAll(function($user, $total, $delta) use ($output) {
            $output->writeln(sprintf(
                "<info>User: %s | Total: %0.3f kWh | Delta: %0.3f kWh</info>",
                $user->getEmail(), $total, $delta
            ));
        });

        return Command::SUCCESS;
    }
}