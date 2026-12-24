<?php

return [
    'title' => 'Blog',
    'date_format' => 'F j, Y',
    'posts' => [
        'singular' => 'post',
        'plural' => 'Blog',
        'title' => 'Title',
        'excerpt' => 'Excerpt',
        'body' => 'Content',
        'publishing' => 'Publishing',
        'status' => 'Status',
        'published_at' => 'Publish date',
        'published_at_hint' => 'You can set a future date: the post will appear on the site at that moment.',
        'published' => 'Published',
        'slug' => 'URL',
        'category' => 'Category',
        'cover' => 'Cover image',
        'meta_title' => 'SEO title',
        'meta_description' => 'SEO description',
        'view' => 'View',
    ],
    'statuses' => [
        'draft' => 'Draft',
        'published' => 'Published',
    ],
    'categories' => [
        'singular' => 'category',
        'plural' => 'Blog categories',
        'name' => 'Name',
        'slug' => 'URL',
        'posts' => 'Posts',
    ],
    'empty' => 'No posts yet.',
    'latest' => 'Latest posts',
    'all' => 'All posts',
    'newer' => 'Newer',
    'older' => 'Older',
    'page' => 'Page :current of :last',
    'settings' => [
        'per_page' => 'Posts per page',
    ],
    'starter' => [
        'title' => 'Welcome',
        'excerpt' => 'The first post on your blog. Edit or delete it in the admin panel.',
        'body' => 'Your site is installed and running. Manage it in the admin panel at /admin.',
    ],
];
