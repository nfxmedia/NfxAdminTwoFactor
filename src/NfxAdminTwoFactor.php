<?php declare(strict_types=1);

namespace Nfx\AdminTwoFactor;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

/**
 * Zweiter Faktor für die Shopware-Administration (Prototyp, nfx 13.11.2026).
 * Nach korrektem Passwort verlangt der Shop einen Code: aus der Authenticator-App (wenn per
 * `bin/console nfx:2fa:totp <user>` eingerichtet), sonst per Mail an die Adresse des Benutzers.
 * Integrationen (client_credentials) und Refresh-Tokens sind nicht betroffen.
 * Notschalter (nur mit Serverzugang): NFX_2FA_DISABLED=1 in der .env des Shops.
 */
class NfxAdminTwoFactor extends Plugin
{
    public function uninstall(UninstallContext $uninstallContext): void
    {
        // Standard von Shopware: Daten bleiben, außer der Betreiber wählt „alle Daten löschen“ (ohne --keep-user-data).
        if (!$uninstallContext->keepUserData()) {
            $this->container->get(Connection::class)->executeStatement('DROP TABLE IF EXISTS `nfx_admin_two_factor`');
        }
    }
}
