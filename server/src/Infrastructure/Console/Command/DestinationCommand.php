<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Link\Entity\LinkWebhook;
use App\Domain\Link\Entity\LinkMqttBroker;
use App\Domain\Link\Port\LinkEventPublisher;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use App\Domain\Link\Exception\DestinationRateLimited;
use Symfony\Component\Console\Output\OutputInterface;
use App\Infrastructure\Persistence\LinkEventFailureCounter;
use App\Infrastructure\Persistence\Repository\LinkApiKeyRepository;

/**
 * Lists the webhooks and MQTT brokers of the links, and re-enables or tests one of them:
 *  `app:destination list|reset|ping`. A destination stops receiving events after `MAX_FAILURES` failures
 *  in a row (see LinkEventSubscription): `reset` clears them once its owner reports it fixed, without contacting it,
 *  and `ping` sends `link.ping`, which clears them when the destination accepts it.
 * The output names the host of a destination only: the path of a webhook can carry a token.
 */
#[AsCommand('app:destination', 'Lists, re-enables or tests the webhooks and MQTT brokers of the links.')]
final class DestinationCommand extends Command
{
    private const array ACTIONS = ['list', 'reset', 'ping'];

    public function __construct(
        private readonly LinkEventPublisher $publisher,
        private readonly LinkApiKeyRepository $repository,
        private readonly LinkEventFailureCounter $failureCounter
    ) {
        parent::__construct();
    }

    /**
     * Declares the action, the destination of a reset or a ping, and the filter of the list.
     */
    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::REQUIRED, implode(', ', self::ACTIONS))
            ->addArgument('id', InputArgument::OPTIONAL, 'UUID of the webhook or MQTT broker to reset or ping')
            ->addOption('disabled', 'd', InputOption::VALUE_NONE, 'Lists the disabled destinations only');
    }

    /**
     * Lists the destinations held by an API key, the webhook first.
     *
     * @return list<LinkWebhook|LinkMqttBroker>
     */
    private static function getDestinations(LinkApiKey $apiKey): array
    {
        return array_values(array_filter([$apiKey->webhook, $apiKey->mqttBroker]));
    }

    /**
     * Picks the destination of the identifier among those of the API key.
     */
    private static function findDestination(LinkApiKey $apiKey, Uuid $id): LinkWebhook|LinkMqttBroker|null
    {
        $isMatching = static fn (LinkWebhook|LinkMqttBroker $destination) => $destination->id->equals($id);
        $matches = array_filter(self::getDestinations($apiKey), $isMatching);

        return reset($matches) ?: null;
    }

    /**
     * Names the kind and the host of a destination.
     */
    private static function describe(LinkWebhook|LinkMqttBroker $destination): string
    {
        return $destination instanceof LinkWebhook
            ? sprintf('webhook to %s', parse_url($destination->url, PHP_URL_HOST))
            : sprintf('MQTT broker %s', $destination->getHost());
    }

    /**
     * Names the links of an API key: the oldest one, and how many others share the key.
     *
     * @author Claude
     */
    private static function describeLinks(LinkApiKey $apiKey): string
    {
        $slugs = $apiKey->getSlugs();
        $others = count($slugs) - 1;

        return $others > 0 ? sprintf('%s (+%d)', $slugs[0], $others) : implode(', ', $slugs);
    }

    /**
     * Prints the destinations, the oldest key first, with their failures in a row.
     */
    private function list(InputInterface $input, SymfonyStyle $io): int
    {
        $isDisabledOnly = (bool) $input->getOption('disabled');
        $rows = [];

        foreach ($this->repository->findWithDestinations() as $apiKey) {
            foreach (self::getDestinations($apiKey) as $destination) {
                if ($isDisabledOnly && $destination->isEnabled()) {
                    continue;
                }

                $rows[] = [
                    $destination->id,
                    self::describeLinks($apiKey),
                    self::describe($destination),
                    sprintf('%d / %d', $destination->failures, LinkWebhook::MAX_FAILURES),
                    $destination->isEnabled() ? 'yes' : 'no'
                ];
            }
        }

        $io->table(['Id', 'Links', 'Destination', 'Failures', 'Enabled'], $rows);

        return Command::SUCCESS;
    }

    /**
     * Clears the failures of the destination, which enables it again.
     */
    private function reset(SymfonyStyle $io, LinkWebhook|LinkMqttBroker $destination): int
    {
        if ($destination->failures === 0) {
            $io->warning(sprintf('The %s has no failure to clear.', self::describe($destination)));

            return Command::SUCCESS;
        }

        $this->failureCounter->reset($destination::class, $destination->id);
        $io->success(sprintf('The %s receives the events again.', self::describe($destination)));

        return Command::SUCCESS;
    }

    /**
     * Sends `link.ping`, describing the link, to the destination at once, within its limit, and reports
     *  whether it accepted it.
     */
    private function ping(SymfonyStyle $io, Link $link, LinkWebhook|LinkMqttBroker $destination): int
    {
        try {
            $isDelivered = $destination instanceof LinkWebhook
                ? $this->publisher->ping($link, $destination)->delivered
                : $this->publisher->pingMqtt($link, $destination);
        } catch (DestinationRateLimited $exception) {
            $io->error(sprintf('The %s is rate limited: try again later.', self::describe($destination)));

            return Command::FAILURE;
        }

        if (!$isDelivered) {
            $io->error(sprintf('The %s did not accept the ping.', self::describe($destination)));

            return Command::FAILURE;
        }

        $io->success(sprintf('The %s accepted the ping.', self::describe($destination)));

        return Command::SUCCESS;
    }

    /**
     * Runs the action given as first argument: the list, or an action on the destination reached by its UUID.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $action = $input->getArgument('action');

        if ($action === 'list') {
            return $this->list($input, $io);
        }

        if (!in_array($action, self::ACTIONS, true)) {
            $io->error(sprintf('Unknown action. Use one of: %s.', implode(', ', self::ACTIONS)));

            return Command::FAILURE;
        }

        $id = $input->getArgument('id');
        $id = is_string($id) ? $id : '';
        $uuid = Uuid::isValid($id) ? Uuid::fromString($id) : null;
        $apiKey = $uuid !== null ? $this->repository->findByDestination($uuid) : null;
        $destination = $apiKey !== null ? self::findDestination($apiKey, $uuid) : null;
        $link = $apiKey?->getOldestLink();

        if ($link === null || $destination === null) {
            $io->error(sprintf('No webhook or MQTT broker has the identifier "%s".', $id));

            return Command::FAILURE;
        }

        return $action === 'reset' ? $this->reset($io, $destination) : $this->ping($io, $link, $destination);
    }
}
