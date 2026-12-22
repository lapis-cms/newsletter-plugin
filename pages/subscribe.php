<?php

// POST /lapis-newsletter/subscribe: handles newsletter signup submissions.
use Lapis\Newsletter\SubscribeHandler;
use Lapis\Routing\Post;
use Tempest\Http\Request;
use Tempest\Http\Response;

return #[Post] static fn (Request $request): Response => \Tempest\Container\get(SubscribeHandler::class)->handle($request);
