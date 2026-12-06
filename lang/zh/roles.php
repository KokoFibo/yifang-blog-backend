<?php

return [
    'developer' => [
        'name' => '开发者',
        'description' => '拥有完整权限，包括管理开发者和超级管理员账户。',
    ],
    'superadmin' => [
        'name' => '超级管理员',
        'description' => '拥有内容、用户和角色的完整权限。',
    ],
    'admin' => [
        'name' => '管理员',
        'description' => '管理内容和较低层级用户，但不能更改角色。',
    ],
    'editor' => [
        'name' => '编辑',
        'description' => '编辑并发布所有文章、分类和媒体。',
    ],
    'author' => [
        'name' => '作者',
        'description' => '撰写和编辑自己的文章，发布需要编辑审核。',
    ],
];
