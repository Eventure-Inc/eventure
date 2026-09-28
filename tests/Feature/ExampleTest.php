<?php

test('guests are redirected to login', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect('/login');
});
