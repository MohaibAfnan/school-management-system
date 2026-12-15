<?php

return [
    // Keep this key stable. CNIC lookup hashes must be re-indexed before rotating it.
    'guardian_identity_hash_key' => env('GUARDIAN_CNIC_HASH_KEY') ?: env('APP_KEY'),
];
