<?php

declare(strict_types=1);

// The `web` group (sessions, cookies, CSRF) has no routes of the app's own: the admin panel
// registers its routes itself, and the public pages are in routes/pages.php, without a session.
