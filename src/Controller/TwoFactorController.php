<?php declare(strict_types=1);

namespace Nfx\AdminTwoFactor\Controller;

use Doctrine\DBAL\Connection;
use Nfx\AdminTwoFactor\Auth\AttemptLimiter;
use Nfx\AdminTwoFactor\Auth\QrCode;
use Nfx\AdminTwoFactor\Auth\Totp;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * App-Einrichtung im Benutzerprofil. Jeder Benutzer ändert nur sich selbst; Integrationen haben keinen Zugriff.
 * Einrichten und Entfernen verlangen das Passwort: eine gekaperte Sitzung allein darf den zweiten Faktor nicht umstellen.
 * Falsche Passwörter zählen wie falsche Codes (gemeinsamer Zähler, Sperre): sonst ließe sich hier mit einer gekaperten
 * Sitzung das Passwort unbegrenzt raten, an der Bremse der Anmeldeseite vorbei.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
class TwoFactorController
{
    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
        private readonly AttemptLimiter $limiter,
    ) {
    }

    #[Route(path: '/api/_action/nfx-2fa/status', name: 'api.action.nfx-2fa.status', methods: ['GET'])]
    public function status(Context $context): JsonResponse
    {
        return new JsonResponse(['app' => (bool) $this->connection->fetchOne(
            'SELECT 1 FROM nfx_admin_two_factor WHERE user_id = :id AND totp_secret IS NOT NULL',
            ['id' => $this->user($context)['id']]
        )]);
    }

    /** Liefert ein neues Geheimnis samt QR-Code. Gespeichert wird erst in confirm(), wenn die App nachweislich passt. */
    #[Route(path: '/api/_action/nfx-2fa/setup', name: 'api.action.nfx-2fa.setup', methods: ['POST'])]
    public function setup(Request $request, Context $context): JsonResponse
    {
        $user = $this->user($context);
        $secret = Totp::newSecret();
        $issuer = parse_url((string) ($_SERVER['APP_URL'] ?? ''), \PHP_URL_HOST) ?: $request->getHost();
        try {
            $qr = QrCode::svg(Totp::uri($secret, $user['username'], $issuer));
        } catch (\InvalidArgumentException) {
            $qr = null; // sehr langer Benutzer- oder Shopname: dann bleibt die Eingabe des Schlüssels von Hand
        }

        return new JsonResponse(['secret' => $secret, 'qr' => $qr]);
    }

    #[Route(path: '/api/_action/nfx-2fa/confirm', name: 'api.action.nfx-2fa.confirm', methods: ['POST'])]
    public function confirm(Request $request, Context $context): JsonResponse
    {
        $user = $this->user($context);
        if (($error = $this->passwordError($request, $user)) !== null) {
            return $error;
        }
        $secret = (string) $request->request->get('secret', '');
        $step = preg_match('/^[A-Z2-7]{32}$/', $secret) ? Totp::match($secret, trim((string) $request->request->get('code', '')), time()) : null;
        if ($step === null) {
            return new JsonResponse(['error' => 'code'], 400);
        }
        // totp_last_step: der Code der Einrichtung gilt nicht noch einmal für eine Anmeldung.
        $this->connection->executeStatement(
            'INSERT INTO nfx_admin_two_factor (user_id, totp_secret, totp_last_step) VALUES (:id, :s, :step)
             ON DUPLICATE KEY UPDATE totp_secret = :s, totp_last_step = :step, mail_code_hash = NULL, mail_code_expires = NULL',
            ['id' => $user['id'], 's' => $secret, 'step' => $step]
        );
        $this->logger->info('nfx 2FA: App eingerichtet', ['user' => $user['username']]);

        return new JsonResponse(['app' => true]);
    }

    #[Route(path: '/api/_action/nfx-2fa/remove', name: 'api.action.nfx-2fa.remove', methods: ['POST'])]
    public function remove(Request $request, Context $context): JsonResponse
    {
        $user = $this->user($context);
        if (($error = $this->passwordError($request, $user)) !== null) {
            return $error;
        }
        $this->connection->executeStatement('UPDATE nfx_admin_two_factor SET totp_secret = NULL, totp_last_step = NULL WHERE user_id = :id', ['id' => $user['id']]);
        $this->logger->warning('nfx 2FA: App entfernt, Anmeldung wieder mit Code per Mail', ['user' => $user['username']]);

        return new JsonResponse(['app' => false]);
    }

    /**
     * @return array{id: string, username: string, password: string}
     */
    private function user(Context $context): array
    {
        $source = $context->getSource();
        $row = $source instanceof AdminApiSource && $source->getUserId() !== null
            ? $this->connection->fetchAssociative('SELECT id, username, password FROM user WHERE id = :id', ['id' => hex2bin($source->getUserId())])
            : false;
        if ($row === false) {
            throw new AccessDeniedHttpException('Nur für angemeldete Admin-Benutzer');
        }

        return $row;
    }

    private function passwordError(Request $request, array $user): ?JsonResponse
    {
        if (!$this->limiter->reserve($user['id'])) {
            return new JsonResponse(['error' => 'locked'], 429);
        }
        if (password_verify((string) $request->request->get('password', ''), (string) $user['password'])) {
            $this->limiter->refund($user['id']);

            return null;
        }
        $this->logger->warning('nfx 2FA: falsches Passwort in der Profilkarte', ['user' => $user['username']]);
        if ($this->limiter->lockedAfterFailure($user['id'])) {
            $this->logger->warning('nfx 2FA: zu viele Fehlversuche, Benutzer vorübergehend gesperrt', ['user' => $user['username']]);

            return new JsonResponse(['error' => 'locked'], 429);
        }

        return new JsonResponse(['error' => 'password'], 400);
    }
}
