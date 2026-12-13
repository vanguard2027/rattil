<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Android app latest version
    |--------------------------------------------------------------------------
    | Served publicly at GET /api/v1/app/version. The Android app compares
    | version_code with its own BuildConfig.VERSION_CODE and prompts the
    | user to download apk_url when a newer build is published.
    |
    | To publish an update after uploading a new APK to the hosting, just
    | raise RATTIL_APP_LATEST_VERSION_CODE / RATTIL_APP_LATEST_VERSION_NAME
    | and point RATTIL_APP_APK_URL to the new file (hosting .env), no code
    | change or app rebuild needed for the check itself.
    */

    'latest_version_code' => (int) env('RATTIL_APP_LATEST_VERSION_CODE', 2),
    'latest_version_name' => env('RATTIL_APP_LATEST_VERSION_NAME', '1.1'),
    // The APK itself is hosted on Google Drive (shared hosting rejects the
    // ~24MB file); this direct-download URL is what the in-app update
    // prompt opens. Update the file id here when publishing a new build.
    'apk_url' => env('RATTIL_APP_APK_URL', 'https://drive.usercontent.google.com/download?id=1e50F5_zJSoO-4bNaJIfVKVI1FyWz59N0&export=download&confirm=t'),
    'release_notes' => env('RATTIL_APP_RELEASE_NOTES', ''),
    'force_update' => filter_var(env('RATTIL_APP_FORCE_UPDATE', false), FILTER_VALIDATE_BOOLEAN),
];
