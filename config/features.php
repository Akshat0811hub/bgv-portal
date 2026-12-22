<?php

return [
    // Master toggle for Monthly Billing, Packages/GST, SPOC & Escalation Matrix, and Admin Bill Approval Pop-Up.
    // Set to true whenever you want to turn all of them back ON in 1 second.
    'enterprise_enabled' => env('ENTERPRISE_FEATURES_ENABLED', false),
];
