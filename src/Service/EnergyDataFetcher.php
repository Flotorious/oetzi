<?php

namespace App\Service;

use App\Entity\UserEnergySnapshot;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;
use Psr\Log\LoggerInterface;

readonly class EnergyDataFetcher
{
    public function __construct(
        private UserRepository $userRepository,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
        private string $mqttPassword,
        private string $mqttUser,
        private string $mqttServer,
        private string $mqttTopic,
    ) {}

    public function fetchAll(callable $onProgress = null): void
    {
        $users = $this->userRepository->findAll();
        $port = 1883;

        foreach ($users as $user) {
            $clientId = 'oetzi_client_' . uniqid();
            $mqtt = new MqttClient($this->mqttServer, $port, $clientId);
            $settings = (new ConnectionSettings())
                ->setUsername($this->mqttUser)
                ->setPassword($this->mqttPassword)
                ->setConnectTimeout(10);

            try {
                $mqtt->connect($settings, true);

                $mqtt->subscribe($this->mqttTopic, function ($topic, $message) use ($mqtt, $user, $onProgress) {
                    $payload = json_decode($message, true);
                    $dataEntry = $payload[0]['data'][0] ?? null;

                    if ($dataEntry) {
                        foreach ($dataEntry as $key => $value) {
                            if (str_starts_with($key, '1-0:1.8.0')) {
                                $currentTotalKwh = (float) $value / 1000;

                                $lastSnapshot = $this->em->getRepository(UserEnergySnapshot::class)->findOneBy(
                                    ['user' => $user],
                                    ['timestamp' => 'DESC']
                                );

                                $snapshot = new UserEnergySnapshot();
                                $snapshot->setUser($user);
                                $snapshot->setConsumptionKwh($currentTotalKwh);

                                if ($lastSnapshot && $lastSnapshot->getConsumptionKwh() > 100) {
                                    $delta = $currentTotalKwh - $lastSnapshot->getConsumptionKwh();
                                    $snapshot->setConsumptionDelta(max(0, $delta));
                                } else {
                                    $snapshot->setConsumptionDelta(0.0);
                                }

                                $snapshot->setTimestamp(isset($dataEntry['ts'])
                                    ? (new \DateTimeImmutable())->setTimestamp((int)$dataEntry['ts'])
                                    : new \DateTimeImmutable()
                                );

                                $this->em->persist($snapshot);
                                $this->em->flush();

                                if ($onProgress) {
                                    $onProgress($user, $currentTotalKwh, $snapshot->getConsumptionDelta());
                                }

                                $mqtt->interrupt();
                            }
                        }
                    }
                }, 0);

                $this->em->getConnection()->prepare('SELECT 1')->executeQuery();
                $mqtt->loop(true, true, 30);
                $mqtt->disconnect();

            } catch (\Exception $e) {
                $this->logger->error("MQTT Error for {$user->getEmail()}: " . $e->getMessage());
            }
        }
    }
}