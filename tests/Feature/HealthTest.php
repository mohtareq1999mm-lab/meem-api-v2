<?php

it('serves the framework health endpoint', function () {
    $this->get('/up')->assertOk();
});
