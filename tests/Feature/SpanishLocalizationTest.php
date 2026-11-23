<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class SpanishLocalizationTest extends TestCase
{
    public function test_login_and_common_validation_messages_are_available_in_spanish(): void
    {
        app()->setLocale('es');

        $this->assertSame('El correo electrónico o la contraseña no son correctos.', __('auth.failed'));
        $this->assertSame('Perfil actualizado.', __('Profile updated.'));
        $errors = Validator::make([], ['file' => 'required'])->errors();
        $this->assertSame('El campo archivo es obligatorio.', $errors->first('file'));
    }
}
