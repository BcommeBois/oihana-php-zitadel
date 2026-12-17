<?php

namespace oihana\zitadel\schema\constants;

use oihana\zitadel\schema\constants\traits\AdministratorTrait;
use oihana\zitadel\schema\constants\traits\ApplicationTrait;
use oihana\zitadel\schema\constants\traits\MachineTrait;
use oihana\zitadel\schema\constants\traits\PasswordTrait;
use oihana\zitadel\schema\constants\traits\QueryTrait;
use oihana\zitadel\schema\constants\traits\ResourceTrait;
use oihana\zitadel\schema\constants\traits\RoleTrait;
use oihana\zitadel\schema\constants\traits\TargetTrait;
use oihana\zitadel\schema\constants\traits\UserTrait;

/**
 * Aggregates all Zitadel schema constants.
 */
class Zitadel
{
    use AdministratorTrait ,
        ApplicationTrait   ,
        MachineTrait       ,
        PasswordTrait      ,
        QueryTrait         ,
        ResourceTrait      ,
        RoleTrait          ,
        TargetTrait        ,
        UserTrait          ;
}
