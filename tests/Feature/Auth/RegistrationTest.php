<?php

// Registrasi publik ditutup: akun dibuat oleh admin lewat menu Users.

test('registration screen is not available', function () {
    $this->get('/register')->assertNotFound();
});

test('guests cannot register', function () {
    $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
});
