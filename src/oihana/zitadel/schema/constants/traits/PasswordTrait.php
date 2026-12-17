<?php

namespace oihana\zitadel\schema\constants\traits;

/**
 * Constants for the properties of the Zitadel password requests.
 */
trait PasswordTrait
{
    public const string CURRENT_PASSWORD = 'currentPassword' ;
    public const string NEW_PASSWORD     = 'newPassword' ;
    public const string SEND_LINK        = 'sendLink' ;
    public const string URL_TEMPLATE     = 'urlTemplate' ;
}
