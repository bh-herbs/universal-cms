<?php

return [
    'title' => 'SEO',
    'social' => [
        'title' => 'Links in social networks',
        'description' => 'What people see when a link to the site is shared. A post shows its own cover, title and description.',
        'image' => 'Default image',
        'image_hint' => 'For pages without their own picture. 1200 × 630 pixels, JPG or PNG.',
        'twitter' => 'X (Twitter) account',
    ],
    'robots' => [
        'description' => 'Tells search engines what not to visit. Opens at :url',
        'hint' => 'Empty: the default text is used, everything is allowed.',
        'subfolder' => 'The site is in a subfolder, and search engines read robots.txt only at the root of the domain. Add these lines to the file there.',
        'static_file' => 'There is a robots.txt file in the public folder. The web server returns it instead of this text. Delete the file with the button below.',
        'remove' => 'Delete the robots.txt file',
        'remove_warning' => 'The text from this page will be used instead. Now the file contains: :text',
        'removed' => 'The file is deleted',
        'not_removed' => 'The file could not be deleted. Delete public/robots.txt in the file manager of the hosting.',
    ],
    'redirects' => [
        'title' => 'Redirects',
        'singular' => 'redirect',
        'from' => 'Old address',
        'from_hint' => 'From the root of the site. It may include parameters: /index.php?id=5. The redirect works even if a page with this address exists.',
        'to' => 'New address',
        'to_hint' => 'A page of the site or a full address of another site.',
        'hits' => 'Visits',
        'last_hit' => 'Last visit',
        'errors' => [
            'from' => 'Enter an address of this site that starts with /.',
            'protected' => 'This address cannot be redirected.',
            'exists' => 'There is already a redirect from this address.',
            'to' => 'Enter an address that starts with / or https://.',
            'loop' => 'The redirects lead back to the old address.',
        ],
    ],
];
