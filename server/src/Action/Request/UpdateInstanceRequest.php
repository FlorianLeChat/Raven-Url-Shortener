<?php

declare(strict_types=1);

namespace App\Action\Request;

use App\Domain\Instance\ValueObject\InstanceSettingsUpdate;

/**
 * Body of `PATCH /v1/instance`: each setting left out, or null, keeps its current value. A group sent replaces the
 *  whole group, the fields it leaves out taking their defaults, except its secret, which a missing or null value
 *  keeps and an empty string removes. A value of the wrong type is refused by the denormalization of the body, the
 *  others by the constraints of each group.
 * The groups are denormalized into the settings of the domain; the key signing the CAPTCHA challenges is never read
 *  from the body (see InstanceSettings::apply()).
 *
 * @author Claude
 */
final class UpdateInstanceRequest extends InstanceSettingsUpdate
{
}
