<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use Random\RandomException;
use App\Responder\MessageTranslator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use App\Domain\Instance\Service\InstanceSetupService;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Domain\Instance\Exception\InstanceAlreadyInitialized;

/**
 * Prints a setup token for a new instance, which its operator types on the setup page of the website to receive the
 *  first administrator API key. The token is printed here only, never written to the logs, and a new one replaces
 *  the previous one. An instance already set up refuses: a lost administrator key is replaced with `app:access-key`.
 *
 * @author Claude
 */
#[AsCommand('app:setup-token', 'Prints a setup token to set up a new instance from its website.')]
final class SetupTokenCommand extends Command
{
    public function __construct(
        private readonly InstanceSetupService $service,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct();
    }

    /**
     * Issues the token and prints it with its lifetime.
     * @throws RandomException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $token = $this->service->issueSetupToken();
        } catch (InstanceAlreadyInitialized $exception) {
            $io->error(MessageTranslator::translate($this->translator, $exception->toMessage()));

            return Command::FAILURE;
        }

        $io->success(sprintf(
            'Setup token, valid for %d minutes: type it on the setup page of the website.',
            InstanceSetupService::SETUP_TOKEN_MINUTES
        ));
        $io->writeln($token);

        return Command::SUCCESS;
    }
}
