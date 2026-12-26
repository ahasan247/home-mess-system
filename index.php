<?php

// Keep Laravel's actual front controller in public/ so its vendor and
// bootstrap paths remain correct when Apache serves the project folder.
require __DIR__ . '/public/index.php';
