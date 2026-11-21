<?php

use Illuminate\Foundation\Console\ServeCommand;

test('the local dev server keeps the temp folder, so file uploads work on Windows', function () {
    expect(ServeCommand::$passthroughVariables)->toContain('TEMP', 'TMP');
});
