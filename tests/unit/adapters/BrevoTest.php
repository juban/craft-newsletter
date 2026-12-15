<?php

namespace juban\newslettertests\unit\adapters;

use Codeception\Stub\Expected;
use Brevo\Client\Api\ContactsApi;
use Brevo\Client\ApiException;
use Brevo\Client\Model\GetExtendedContactDetails;
use juban\newsletter\adapters\Brevo;
use Yii;
use yii\log\Logger;


class BrevoTest extends \Codeception\Test\Unit
{
    /**
     * @var \UnitTester
     */
    protected $tester;

    private $brevo;

    private $originalLogger;

    private $logger;

    public function testGetClientContactApi(): void
    {
        $contactApi = $this->make(ContactsApi::class);
        $this->brevo->setClientContactApi($contactApi);

        self::assertInstanceOf(ContactsApi::class, $this->brevo->clientContactApi);
    }

    public function testUserAlreadyExistedCantSubscribeTwice(): void
    {
        $email = "mozelle.remy@gmail12345.com";

        $contactApi = $this->make(ContactsApi::class, [
            'getContactInfo' => new GetExtendedContactDetails(),
            'createContact'  => Expected::never(),
        ]);
        $this->brevo->setClientContactApi($contactApi);
        $isSubscribe = $this->brevo->subscribe($email);

        self::assertTrue($isSubscribe);
    }

    public function testUserNotExist(): void
    {
        $email = "mozelle.remy@gmail12345.com";

        $contactApi = $this->make(ContactsApi::class, [
            'getContactInfo' => function () {
                throw new ApiException();
            },
            'createContact'  => function ($contact) {
                self::assertNull($contact['listIds']);
                self::assertEquals('mozelle.remy@gmail12345.com', $contact['email']);
            }
        ]);

        $this->brevo->setClientContactApi($contactApi);
        $isSubscribe = $this->brevo->subscribe($email);

        self::assertTrue($isSubscribe);
    }

    public function testUserCanSubscribeToTheList(): void
    {
        $email = "mozelle.remy@gmail12345.com";
        $this->brevo->listId = 22;

        $contactApi = $this->make(ContactsApi::class, [
            'getContactInfo' => function () {
                throw new ApiException();
            },
            'createContact'  => function ($contact) {
                self::assertEquals(22, $contact['listIds'][0]);
                self::assertIsNumeric($contact['listIds'][0]);
                self::assertEquals('mozelle.remy@gmail12345.com', $contact['email']);
            },
        ]);

        $this->brevo->setClientContactApi($contactApi);
        $isSubscribe = $this->brevo->subscribe($email);

        self::assertTrue($isSubscribe);
    }

    public function testUserCanSubscribeToTheListWithDoi(): void
    {
        $email = "mozelle.remy@gmail12345.com";
        $this->brevo->doi = true;
        $this->brevo->doiTemplateId = 156;
        $this->brevo->listId = 35;
        $this->brevo->doiRedirectionUrl = 'https://www.somedomain.com/return-url';

        $contactApi = $this->make(ContactsApi::class, [
            'getContactInfo'   => function () {
                throw new ApiException();
            },
            'createDoiContact' => function ($contact) {
                self::assertEquals(35, $contact['includeListIds'][0]);
                self::assertIsNumeric($contact['includeListIds'][0]);
                self::assertEquals('mozelle.remy@gmail12345.com', $contact['email']);
                self::assertEquals(156, $contact['templateId']);
                self::assertIsNumeric($contact['templateId']);
                self::assertEquals('https://www.somedomain.com/return-url', $contact['redirectionUrl']);
            },
        ]);

        $this->brevo->setClientContactApi($contactApi);
        $isSubscribe = $this->brevo->subscribe($email);

        self::assertTrue($isSubscribe);
    }

    public function testExistingUserCanSubscribeToList(): void
    {
        $email = "mozelle.remy@gmail12345.com";
        $this->brevo->listId = 75;

        $contactApi = $this->make(ContactsApi::class, [
            'getContactInfo' => function () {
                return new GetExtendedContactDetails(['email' => "mozelle.remy@gmail12345.com"]);
            },
            'updateContact'  => function ($email, $contact) {
                self::assertEquals(75, $contact['listIds'][0]);
                self::assertIsNumeric($contact['listIds'][0]);
            },
        ]);

        $this->brevo->setClientContactApi($contactApi);
        $isSubscribe = $this->brevo->subscribe($email);

        self::assertTrue($isSubscribe);
    }

    public function testFailedSubscriptionWithHandledStatusBadRequest(): void
    {
        $email = "mozelle.remy@gmail12345.com";

        $contactApi = $this->make(ContactsApi::class, [
            'getContactInfo' => function () {
                throw new ApiException("", 400);
            },
            'createContact'  => function () {
                throw new ApiException("", 400);
            }
        ]);

        $this->brevo->setClientContactApi($contactApi);
        $isSubscribe = $this->brevo->subscribe($email);

        self::assertFalse($isSubscribe);
        self::assertEquals('The newsletter service is not available at that time. Please, try again later.', $this->brevo->getSubscriptionError());
    }

    public function testFailedSubscriptionWithHandledStatusServerError(): void
    {
        $email = "mozelle.remy@gmail12345.com";

        $contactApi = $this->make(ContactsApi::class, [
            'getContactInfo' => function () {
                throw new ApiException("", 503);
            },
            'createContact'  => function () {
                throw new ApiException("", 503);
            }
        ]);

        $this->brevo->setClientContactApi($contactApi);
        $isSubscribe = $this->brevo->subscribe($email);

        self::assertFalse($isSubscribe);
        self::assertEquals('The newsletter service is not available at that time. Please, try again later.', $this->brevo->getSubscriptionError());
    }

    public function testNewContactNotFoundIsNotLoggedAsError(): void
    {
        $email = "mozelle.remy@gmail12345.com";

        $contactApi = $this->make(ContactsApi::class, [
            'getContactInfo' => static function () use ($email) {
                throw new ApiException("[404] Client error: `GET https://api.brevo.com/v3/contacts/" . $email . "`", 404, [], '{"code":"document_not_found","message":"Contact does not exist"}');
            },
            'createContact'  => Expected::once(),
        ]);

        $this->brevo->setClientContactApi($contactApi);
        $isSubscribe = $this->brevo->subscribe($email);

        self::assertTrue($isSubscribe);
        self::assertNull($this->brevo->getSubscriptionError());
        self::assertSame([], $this->_getLoggedMessages([Logger::LEVEL_ERROR, Logger::LEVEL_WARNING]));
    }

    public function testFailureIsLoggedWithoutPersonalData(): void
    {
        $email = "mozelle.remy@gmail12345.com";

        $contactApi = $this->make(ContactsApi::class, [
            'getContactInfo' => static function () use ($email) {
                throw new ApiException("[401] Client error: `GET https://api.brevo.com/v3/contacts/" . $email . "`", 401, [], '{"code":"unauthorized","message":"Key not found"}');
            },
            'createContact'  => static function () use ($email) {
                throw new ApiException("[500] Server error: `POST https://api.brevo.com/v3/contacts` " . $email, 500, [], '{"code":"internal_error","message":"Could not process ' . $email . '"}');
            },
        ]);

        $this->brevo->setClientContactApi($contactApi);
        $isSubscribe = $this->brevo->subscribe($email);

        self::assertFalse($isSubscribe);
        self::assertEquals('The newsletter service is not available at that time. Please, try again later.', $this->brevo->getSubscriptionError());

        $errors = $this->_getLoggedMessages([Logger::LEVEL_ERROR]);
        self::assertCount(2, $errors);
        self::assertStringContainsString('(401)', $errors[0]);
        self::assertStringContainsString('code: unauthorized', $errors[0]);
        self::assertStringContainsString('(500)', $errors[1]);
        self::assertStringContainsString('code: internal_error', $errors[1]);
        foreach ($this->_getLoggedMessages([Logger::LEVEL_ERROR, Logger::LEVEL_WARNING, Logger::LEVEL_INFO]) as $message) {
            self::assertStringNotContainsString($email, $message);
            self::assertStringNotContainsString('gmail12345', $message);
        }
    }

    protected function _before()
    {
        $this->brevo = new Brevo();
        $this->brevo->apiKey = 'randomKey';

        $this->originalLogger = Yii::getLogger();
        $this->logger = new class() extends Logger {
            public array $records = [];

            public function init(): void
            {
            }

            public function log($message, $level, $category = 'application'): void
            {
                $this->records[] = [$message, $level, $category];
            }
        };
        Yii::setLogger($this->logger);
    }

    protected function _after()
    {
        Yii::setLogger($this->originalLogger);
    }

    /**
     * Returns the messages logged by the Brevo adapter for the given levels.
     */
    private function _getLoggedMessages(array $levels): array
    {
        $messages = [];
        foreach ($this->logger->records as [$message, $level, $category]) {
            if (in_array($level, $levels, true) && str_starts_with((string)$category, Brevo::class)) {
                $messages[] = is_string($message) ? $message : print_r($message, true);
            }
        }

        return $messages;
    }
}
