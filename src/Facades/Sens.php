<?php

namespace Daworks\SimpleNEasyNotification\Facades;

use Daworks\SimpleNEasyNotification\Package;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Daworks\SimpleNEasyNotification\Sms\SmsClient sms()
 * @method static \Daworks\SimpleNEasyNotification\AlimTalk\AlimTalkClient alimTalk()
 * @method static \Daworks\SimpleNEasyNotification\BrandMessage\BrandMessageClient brandMessage()
 * @method static \Daworks\SimpleNEasyNotification\Mail\MailClient mail()
 *
 * @see \Daworks\SimpleNEasyNotification\SensManager
 */
class Sens extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Package::BINDING;
    }
}
