<?php declare(strict_types=1);

namespace Nfx\AdminTwoFactor\Command;

use Doctrine\DBAL\Connection;
use Nfx\AdminTwoFactor\Auth\Totp;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Weg für den Betreiber, z. B. bei verlorenem Handy: --remove schaltet den Benutzer zurück auf Code per Mail.
 * Ohne --remove richtet der Befehl die App ein und gibt den otpauth-Link aus. Benutzer nehmen dafür ihr Profil.
 */
#[AsCommand(name: 'nfx:2fa:totp', description: 'Authenticator-App für einen Admin-Benutzer einrichten oder entfernen')]
class TotpCommand extends Command
{
    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('username', InputArgument::REQUIRED)
            ->addOption('remove', null, InputOption::VALUE_NONE)
            ->addOption('unlock', null, InputOption::VALUE_NONE, 'Sperre nach zu vielen Fehlversuchen aufheben')
            ->addOption('issuer', null, InputOption::VALUE_REQUIRED, 'Name in der App', 'Shopware');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $username = (string) $input->getArgument('username');
        $id = $this->connection->fetchOne('SELECT id FROM user WHERE username = :u', ['u' => $username]);
        if ($id === false) {
            $output->writeln('<error>Benutzer nicht gefunden</error>');

            return self::FAILURE;
        }
        if ($input->getOption('unlock')) {
            $this->connection->executeStatement('UPDATE nfx_admin_two_factor SET locked_until = NULL, failed_attempts = 0, lock_count = 0 WHERE user_id = :id', ['id' => $id]);
            $output->writeln('Sperre aufgehoben.');

            return self::SUCCESS;
        }
        if ($input->getOption('remove')) {
            $this->connection->executeStatement('UPDATE nfx_admin_two_factor SET totp_secret = NULL, totp_last_step = NULL WHERE user_id = :id', ['id' => $id]);
            $output->writeln('App entfernt, Anmeldung jetzt mit Code per Mail.');

            return self::SUCCESS;
        }
        $secret = Totp::newSecret();
        $this->connection->executeStatement(
            'INSERT INTO nfx_admin_two_factor (user_id, totp_secret) VALUES (:id, :s) ON DUPLICATE KEY UPDATE totp_secret = :s, totp_last_step = NULL',
            ['id' => $id, 's' => $secret]
        );
        $output->writeln(Totp::uri($secret, $username, (string) $input->getOption('issuer')));

        return self::SUCCESS;
    }
}
