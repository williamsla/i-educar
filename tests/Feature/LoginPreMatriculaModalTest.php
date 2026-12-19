<?php

use Tests\TestCase;

uses(TestCase::class);

test('login page shows the pre-enrollment modal when it is enabled', function () {
    config([
        'app.login_pre_matricula_modal' => true,
        'app.pre_matricula_url' => '/pre-matricula-digital',
    ]);

    $this->get('/login')
        ->assertOk()
        ->assertSee('id="modal-pre-matricula"', false)
        ->assertSee('Ir para a Pré-Matrícula Digital', false)
        ->assertSee('href="/pre-matricula-digital"', false);
});

test('login page hides the pre-enrollment modal when it is disabled', function () {
    config([
        'app.login_pre_matricula_modal' => false,
    ]);

    $this->get('/login')
        ->assertOk()
        ->assertDontSee('id="modal-pre-matricula"', false)
        ->assertDontSee('Acesse a Pré-Matrícula Digital', false);
});
