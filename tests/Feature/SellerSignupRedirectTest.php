<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('opens the seller sign-up form for a guest', function () {
    $this->get('/sell/signup')->assertOk()->assertSee('Create your seller account');
});

it('sends a signed-in user to their own home instead of the storefront', function () {
    $this->actingAs(User::factory()->create(['role' => 'customer']))->get('/sell/signup')->assertRedirect('/my-account');
});
