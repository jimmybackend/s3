<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;
use RuntimeException;

/** Operator supplied public OAuth registration metadata, never inferred from HTTP Host. */
final class MailOAuthDesktopProfile
{
    public static function request(array $config,string $provider):MailOAuthRequest
    {
        if (($config['desktop_setup_enabled']??false)!==true || ($config['desktop_oauth_enabled']??false)!==true) throw new RuntimeException('Desktop OAuth disabled.');
        if (!in_array($provider,['gmail','microsoft'],true)) throw new RuntimeException('Invalid provider.');
        (new MailSetupAvailability($config))->requireAvailable($provider);
        $profile=$config['oauth_clients'][$provider]??null;
        if (!is_array($profile) || !is_string($profile['client_id']??null) || !is_string($profile['redirect_uri']??null)) throw new RuntimeException('OAuth client unavailable.');
        $request=new MailOAuthRequest($provider,$profile['client_id'],$profile['redirect_uri']);
        $parts=parse_url($request->redirectUri());
        if (!in_array($parts['path']??null,['/mail/oauth-callback.php','/drive/mail/oauth-callback.php'],true)) throw new RuntimeException('Unexpected callback path.');
        return $request;
    }
}
