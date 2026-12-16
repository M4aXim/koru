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

namespace Koru\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Koru\Entities\Forum;
use Koru\Entities\Topic;
use Koru\NewPost;
use Koru\PostForm;

class TopicsController extends BaseController
{
    /**
     * A page of a topic's posts. Any other spelling of the address, such as an old slug, redirects to the canonical one.
     *
     * @param string $key  the topic's ID and slug, such as `42-hello-there`
     * @param string $page the page number; page 1 has none
     */
    public function show(string $key, string $page = '1'): RedirectResponse|string
    {
        $topic = model('TopicModel')->findForReading((int) $key);
        $page  = (int) $page;

        if (! $topic instanceof Topic) {
            throw PageNotFoundException::forPageNotFound();
        }

        $perPage = $this->config->postsPerPage;
        $pages   = Topic::pageOf($topic->last_position ?? 1, $perPage);

        if ($page < 1 || $page > $pages) {
            throw PageNotFoundException::forPageNotFound();
        }

        $redirect = $this->redirectToCanonical($topic->link($page));

        if ($redirect instanceof RedirectResponse) {
            return $redirect;
        }

        model('TagModel')->loadFor([$topic]);

        $form = null;

        if (service('koruPolicy')->can('topics.reply', $topic)) {
            $form          = new PostForm($topic->replyLink());
            $form->refusal = service('koruPosting')->refusal($topic->forum, $topic);
        }

        return $this->view('topic', $topic->link($page), [
            'forum'    => $topic->forum,
            'topic'    => $topic,
            'posts'    => model('PostModel')->onPage($topic->id, $page, $perPage),
            'page'     => $page,
            'pages'    => $pages,
            'pageLink' => $topic->link(...),
            'form'     => $form,
        ]);
    }

    /**
     * The form to start a topic in a forum.
     *
     * @param string $key the forum's ID and slug
     */
    public function new(string $key): ResponseInterface|string
    {
        $forum = $this->forum($key);

        if (! auth()->loggedIn()) {
            return $this->signIn();
        }

        $form = $this->formFor($forum);

        if ($form->refusal !== null) {
            $this->response->setStatusCode(403);
        }

        return $this->page($forum, $form);
    }

    /**
     * Starts a topic, or shows the form again with what is wrong.
     */
    public function create(string $key): ResponseInterface|string
    {
        $forum = $this->forum($key);

        if (! auth()->loggedIn()) {
            return $this->signIn();
        }

        $form = $this->formFor($forum);
        $form->fill($this->request);

        if (! $form->canBeSaved()) {
            $this->response->setStatusCode(422);

            return $this->page($forum, $form);
        }

        $topic = service('koruPosting')->start($forum, $form->title, new NewPost(auth()->user(), $form->body, $this->request->getIPAddress()));

        return $this->saved($topic->link());
    }

    private function forum(string $key): Forum
    {
        return model('ForumModel')->findReadable((int) $key) ?? throw PageNotFoundException::forPageNotFound();
    }

    private function formFor(Forum $forum): PostForm
    {
        $form          = new PostForm($forum->newTopicLink(), hasTitle: true);
        $form->refusal = service('koruPosting')->refusal($forum);

        return $form;
    }

    private function page(Forum $forum, PostForm $form): string
    {
        return $this->view('new_topic', $forum->newTopicLink(), ['forum' => $forum, 'form' => $form]);
    }
}
