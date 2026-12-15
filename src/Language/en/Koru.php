<?php

declare(strict_types=1);

/**
 * This file is part of Koru.
 *
 * (c) Lonnie Ezell <lonnieje@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

return [
    'forum'              => 'Forum',
    'emptyTitle'         => 'No discussions yet.',
    'emptyHint'          => 'Topics will show up here once the first one is started.',
    'home'               => 'Home',
    'menu'               => 'Menu',
    'categories'         => 'Categories',
    'about'              => 'About this forum',
    'welcomeTitle'       => 'Welcome',
    'welcomeText'        => 'Ask questions, share what you’re building and help others along the way.',
    'noForumsTitle'      => 'No forums yet.',
    'noForumsHint'       => 'Forums will show up here once an admin adds them.',
    'noForumsInCategory' => 'No forums in this category yet.',
    'subforums'          => 'Subforums',
    'externalLink'       => '(external link)',
    'topicCount'         => '{0, plural, =1{# topic} other{# topics}}',
    'postCount'          => '{0, plural, =1{# post} other{# posts}}',
    'lastPost'           => 'Last post',
    'noPostsYet'         => 'No posts yet',
    'forums'             => 'Forums',
    'type'               => 'Type',
    'typeCategory'       => 'Category',
    'typeForum'          => 'Forum',
    'typeLink'           => 'Link',
    'title'              => 'Title',
    'slug'               => 'Slug',
    'slugHint'           => 'Used in the forum’s address. Left empty, it is made from the title.',
    'parent'             => 'Parent',
    'parentHint'         => 'The category or forum this one sits under. Leave it empty for the top level.',
    'parentInvalid'      => 'The parent must be a category or a forum.',
    'parentIsDescendant' => 'A forum can’t go under itself or a forum inside it.',
    'position'           => 'Position',
    'positionHint'       => 'Lower numbers come first among forums with the same parent.',
    'linkUrl'            => 'Link address',
    'linkUrlHint'        => 'Only for link forums: where the forum links to.',
    'linkUrlRequired'    => 'A link forum needs an http or https address.',
    'linkHasChildren'    => 'A forum with forums under it can’t become a link. Move them first.',
    'unnamedTreeChange'  => 'Change the parent, type or link address of forums with update() and their IDs.',
    'slugOfManyEmptied'  => 'Empty the slug of one forum at a time, so that it is made from its title.',
    'isOpen'             => 'Open for new topics',
    'description'        => 'Description',
    'noTopicsTitle'      => 'No topics in this forum yet.',
    'pinned'             => 'Pinned',
    'replyCount'         => '{0, plural, =1{# reply} other{# replies}}',
    'pages'              => 'Pages',
    'olderTopics'        => 'Older topics',
    'topicLists'         => 'Topic lists',
    'tabRecent'          => 'Recent',
    'tabUnanswered'      => 'Unanswered',
    'noUnanswered'       => 'Every topic has a reply.',
    'tabMine'            => 'My topics',
    'noMine'             => 'You have no published topics yet.',
    'noOlderTopics'      => 'No older topics.',
    'signIn'             => 'Sign in',
    'signInText'         => 'Sign in to start topics and reply.',
    'breadcrumbs'        => 'Breadcrumbs',
    'newTopic'           => 'New topic',
    'reply'              => 'Reply',
    'countersRebuilt'    => 'Counters rebuilt.',
    'seederNeedsFaker'   => 'The Koru seeder needs fakerphp/faker: composer require --dev fakerphp/faker',
];
