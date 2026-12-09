<?php declare(strict_types=1);

namespace Nfx\AdminTwoFactor;

use Shopware\Core\Framework\Plugin;

/**
 * Zweiter Faktor für die Shopware-Administration (Prototyp, nfx 13.11.2026).
 * Nach korrektem Passwort verlangt der Shop einen Code: aus der Authenticator-App (wenn per
 * `bin/console nfx:2fa:totp <user>` eingerichtet), sonst per Mail an die Adresse des Benutzers.
 * Integrationen (client_credentials) und Refresh-Tokens sind nicht betroffen.
 * Notschalter (nur mit Serverzugang): NFX_2FA_DISABLED=1 in der .env des Shops.
 */
class NfxAdminTwoFactor extends Plugin
{
}
