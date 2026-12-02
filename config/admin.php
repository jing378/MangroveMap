<?php

return [
    /*
    | The super admin layer: the System console, System Status and Approvals, where regular admins'
    | deletions, role changes and AI model changes wait for a super admin (App\Services\AdminActions).
    | Off (the default for now): super admins use the regular admin pages like any admin, every admin's
    | action runs at once, and the console, System Status and Approvals pages are hidden (404).
    */
    'super_admin_enabled' => (bool) env('SUPER_ADMIN_ENABLED', false),
];
