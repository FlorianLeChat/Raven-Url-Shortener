<?php

declare(strict_types=1);

namespace App\Action\Request;

use Symfony\Component\Validator\Constraints as Assert;
use App\Domain\Instance\ValueObject\InstanceSettingsUpdate;

/**
 * Body of `POST /v1/instance/setup`: the setup token printed by `app:setup-token` and the settings chosen for the
 *  instance, read like the body of `PATCH /v1/instance` (see UpdateInstanceRequest). The features left out stay open,
 *  the other settings left out keep their defaults.
 *
 * @author Claude
 */
final class SetUpInstanceRequest extends InstanceSettingsUpdate
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public string $token = '';
}
