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
use Koru\Entities\Post;
use Koru\Entities\Topic;
use Koru\NewPost;
use Koru\PostForm;
use Koru\PostingRefusal;

class PostsController extends BaseController
{
    /**
     * A post's permalink: redirects to the topic page that holds it, at the post. The redirect is temporary, because
     * changing `postsPerPage` moves posts to other pages.
     */
    public function show(string $id): RedirectResponse
    {
        $post = model('PostModel')->findForPermalink((int) $id);

        if (! $post instanceof Post) {
            throw PageNotFoundException::forPageNotFound();
        }

        $topic = new Topic(['id' => $post->topic_id, 'slug' => $post->topic_slug]);
        $page  = Topic::pageOf($post->position, $this->config->postsPerPage);

        return redirect()->to($topic->link($page) . '#p' . $post->id);
    }

    /**
     * Adds a reply to a topic, or shows the form again with what is wrong.
     *
     * @param string $key the topic's ID and slug
     */
    public function create(string $key): ResponseInterface|string
    {
        $topic = model('TopicModel')->findForReading((int) $key) ?? throw PageNotFoundException::forPageNotFound();

        if (! auth()->loggedIn()) {
            return $this->signIn();
        }

        $form = new PostForm($topic->replyLink());
        $form->fill($this->request);

        $mayReply = service('koruPolicy')->can('topics.reply', $topic);
        $postId   = $mayReply && $form->canBeSaved()
            ? service('koruPosting')->reply($topic, new NewPost(auth()->user(), $form->body, $this->request->getIPAddress()))
            : null;

        if ($postId !== null) {
            // The permalink finds the page. It also differs from the topic's address, which a browser already there would
            // not load again for another `#`.
            return $this->saved(url_to('koru-post', $postId));
        }

        // Without anything wrong in the form, the topic was locked in the meantime.
        if (! $mayReply || $form->canBeSaved()) {
            $form->refusal = new PostingRefusal(lang('Koru.cantReply'));
        }

        $this->response->setStatusCode(422);

        return $this->view('reply', $topic->link(), ['topic' => $topic, 'form' => $form]);
    }
}
