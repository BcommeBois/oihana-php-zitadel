<?php

namespace oihana\zitadel\schema\constants\traits;

/**
 * Constants for the properties of the Zitadel machine users, their keys and their grants.
 */
trait MachineTrait
{
    public const string ACCESS_TOKEN_TYPE = 'accessTokenType' ;
    public const string EXPIRATION_DATE   = 'expirationDate' ;
    public const string KEY_ID            = 'keyId' ;
    public const string KEYFILE           = 'keyfile' ;
    public const string MACHINE           = 'machine' ;
    public const string ORGANIZATION_ID   = 'organizationId' ;
    public const string USER_GRANT_ID     = 'userGrantId' ;
    public const string USER_ID           = 'userId' ;
}
