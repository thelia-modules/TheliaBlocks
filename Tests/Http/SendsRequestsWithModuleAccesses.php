<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TheliaBlocks\Tests\Http;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\ProfileModule;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;
use TheliaBlocks\Model\BlockGroup;
use TheliaBlocks\TheliaBlocks;

/**
 * Requests sent by a visitor, or by an administrator holding nothing but the given accesses on the module.
 */
trait SendsRequestsWithModuleAccesses
{
    private AdminSessionInjector $injector;

    protected function setUp(): void
    {
        parent::setUp();

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);
    }

    protected function tearDown(): void
    {
        $this->injector->clear();

        parent::tearDown();
    }

    /**
     * @param list<string>                $accesses  held on the module, none for a profile which does not name it
     * @param array<string, list<string>> $resources accesses held on the resources of the back office
     */
    private function logIn(array $accesses, array $resources = []): void
    {
        $admin = $this->createFixtureFactory()->restrictedAdmin($resources);

        if ([] !== $accesses) {
            $access = new AccessManager(0);
            $access->build($accesses);

            (new ProfileModule())
                ->setProfileId($admin->getProfileId())
                ->setModuleId(TheliaBlocks::getModuleId())
                ->setAccess($access->getAccessValue())
                ->save();
        }

        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);

        // Building the profile leaves a request without a session on the stack, which the pages would read.
        $requestStack = $this->getService(RequestStack::class);
        while (null !== ($request = $requestStack->getCurrentRequest()) && !$request->hasSession()) {
            $requestStack->pop();
        }
    }

    private function statusCode(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    private function content(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    private function blockGroup(int $visible, string $text): BlockGroup
    {
        $group = new BlockGroup();
        $group->setVisible($visible)
            ->setSlug('group-'.bin2hex(random_bytes(4)))
            ->setLocale('en_US')
            ->setTitle('Block group')
            ->setJsonContent(json_encode([['type' => ['id' => 'blockText'], 'data' => ['value' => $text]]], \JSON_THROW_ON_ERROR))
            ->save();

        return $group;
    }
}
