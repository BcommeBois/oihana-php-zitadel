<?php

namespace oihana\zitadel\schema\constants\traits;

/**
 * Constants for the properties shared by the Zitadel resources (applications, targets, machine users, keys).
 */
trait ResourceTrait
{
    public const string ACTIVE        = 'active' ;
    public const string CREATION_DATE = 'creationDate' ;
    public const string DESCRIPTION   = 'description' ;
    public const string ID            = 'id' ;
    public const string NAME          = 'name' ;
    public const string TYPE          = 'type' ;
}
