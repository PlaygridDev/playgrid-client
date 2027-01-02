<?php

namespace Modules\Globals\Donations\Integrations\Handlers;

use Modules\Globals\Donations\Integrations\DTO\CheckoutResponse;
use Modules\Globals\Donations\Integrations\PaymentHandler;
use Modules\Globals\Donations\Integrations\HandlerInterface;
use Modules\Globals\Donations\Integrations\Exceptions\PaymentWebhookException;

class PayPalych extends PaymentHandler implements HandlerInterface
{

    /**
     * Включить способ оплаты: true - включён, false - выключен.
     */
    private static bool $status = false;

    /**
     * Идентификатор способа оплаты. Не меняйте: от него зависят адрес вебхука и логотип.
     *
     * Адрес вебхука (Result URL) для личного кабинета PayPalych:
     * https://ваш-сайт/payment/webhook/paypalych
     */
    private static string $identifier = 'paypalych';

    /**
     * Описание платежа, которое игрок увидит на странице оплаты.
     */
    private static array $orderDescription = [
        'ru' => 'Пополнение баланса',
        'en' => 'Balance top-up',
    ];

    /**
     * Валюта счёта: RUB, USD или EUR.
     */
    private static string $currency = 'RUB';

    /**
     * Место в списке способов оплаты.
     */
    private static int $sortOrder = 1;

    /**
     * Данные магазина из личного кабинета PayPalych.
     */
    private static array $config = [
        'shop_id'               => '',    // Shop ID магазина
        'token'                 => '',    // API токен
        'payer_pays_commission' => false, // true - комиссию платит игрок, false - магазин
    ];

    /**
     * Прокси для подключения к PayPalych.
     *
     * Сначала запрос отправляется напрямую. Если PayPalych не отвечает, прокси пробуются по порядку сверху вниз.
     * Рабочий прокси запоминается, и следующие платежи идут сразу через него.
     * Если прокси не нужны, оставьте список пустым: private static array $proxies = [];
     */
    private static array $proxies = [
        // [
        //     'type'     => 'https',       // тип прокси: https или socks5
        //     'host'     => '203.0.113.10', // адрес прокси
        //     'port'     => 8080,          // порт
        //     'username' => '',            // логин, оставьте пустым, если не требуется
        //     'password' => '',            // пароль, оставьте пустым, если не требуется
        //     'timeout'  => 5,             // сколько секунд ждать соединения, потом пробуем следующий прокси
        // ],
    ];

    /**
     * IP-адреса, с которых разрешены вебхуки. Если список пуст, проверяется только подпись.
     */
    private static array $allowedIps = [];

    private const API_URL = 'https://pal24.pro/api/v1/bill/create';
    private const DIRECT_TIMEOUT = 5;
    private const DIRECT_TIMEOUT_WITH_PROXY = 2;
    private const RESPONSE_TIMEOUT = 15;
    private const RESPONSE_TIMEOUT_WITH_PROXY = 5;
    private const TOTAL_TIMEOUT = 25;
    private const ROUTE_CACHE_KEY = 'paypalych_route';
    private const ROUTE_CACHE_TTL = 600;

    public function __construct()
    {
        $this->setStatus(self::$status);
        $this->setIdentifier(self::$identifier);
        $this->setSortOrder(self::$sortOrder);
        $this->setDescription(self::$orderDescription);
        $this->setCurrency(self::$currency);
        $this->setConfig(self::$config);
        $this->setAllowedIps(self::$allowedIps);
    }

    public function checkout(array $orderData): CheckoutResponse
    {
        $this->checkSettings();

        if (empty($orderData['order_id']) || empty($orderData['amount']) || $orderData['amount'] <= 0) {
            throw new \Exception('Invalid order data');
        }

        $description = $this->getDescription(select_lang());

        $bill = [
            'amount'      => $orderData['amount'],
            'currency_in' => $this->getCurrency(),
            'order_id'    => $orderData['order_id'],
            'custom'      => $orderData['order_id'],
            'shop_id'     => $this->getConfig('shop_id'),
            'type'        => 'normal',
            'name'        => $description,
            'description' => $description,
        ];

        if ($this->getConfig('payer_pays_commission')) {
            $bill['payer_pays_commission'] = 1;
        }

        $response = $this->createBill($bill);

        if (empty($response['success']) || empty($response['link_page_url'])) {
            if ($response !== null) {
                log_write('payment_errors', 'PayPalych: ' . json_encode($response, JSON_UNESCAPED_UNICODE));
            }
            throw new \Exception('PayPalych is unavailable, please try again or choose another payment method');
        }

        return new CheckoutResponse($response['link_page_url']);
    }

    public function webhook(): bool
    {
        try {
            $this->checkSettings();

            foreach (['InvId', 'OutSum', 'Status', 'SignatureValue'] as $field) {
                if (empty($_POST[$field]) || !is_string($_POST[$field])) {
                    throw new PaymentWebhookException('PayPalych: missing field ' . $field);
                }
            }

            $orderId = $_POST['InvId'];

            if (!preg_match('/^Order:[A-Za-z0-9]{8,11}$/D', $orderId)) {
                throw new PaymentWebhookException('PayPalych: invalid order id');
            }

            if (!hash_equals($this->getWebhookSignature($_POST), $_POST['SignatureValue'])) {
                throw new PaymentWebhookException('PayPalych: invalid signature, order ' . $orderId);
            }

            if (!in_array($_POST['Status'], ['SUCCESS', 'OVERPAID'], true)) {
                throw new PaymentWebhookException('PayPalych: order ' . $orderId . ' is not paid, status ' . $_POST['Status']);
            }

            $this->setOrderId($orderId);
            $this->setPaymentId((string) ($_POST['TrsId'] ?? ''));

            return true;
        } catch (\Exception $e) {
            log_write('payment_errors', $e->getMessage());
            return false;
        }
    }

    public function getWebhookSignature(array $data): string
    {
        return strtoupper(md5($data['OutSum'] . ':' . $data['InvId'] . ':' . $this->getConfig('token')));
    }

    private function checkSettings(): void
    {
        if (empty($this->getConfig('shop_id')) || empty($this->getConfig('token'))) {
            throw new \Exception('PayPalych: shop_id and token are required');
        }
    }

    private function createBill(array $bill): ?array
    {
        $routes = ['direct' => null];
        foreach (self::$proxies as $number => $proxy) {
            if (!empty($proxy['host']) && !empty($proxy['port'])) {
                $routes['proxy' . ($number + 1)] = $proxy;
            }
        }

        $hasProxy = count($routes) > 1;
        $directTimeout = $hasProxy ? self::DIRECT_TIMEOUT_WITH_PROXY : self::DIRECT_TIMEOUT;
        $responseTimeout = $hasProxy ? self::RESPONSE_TIMEOUT_WITH_PROXY : self::RESPONSE_TIMEOUT;

        $lastRoute = \Cache::get(self::ROUTE_CACHE_KEY);
        if (is_string($lastRoute) && array_key_exists($lastRoute, $routes)) {
            $routes = [$lastRoute => $routes[$lastRoute]] + $routes;
        }

        $deadline = microtime(true) + self::TOTAL_TIMEOUT;

        foreach ($routes as $name => $proxy) {
            $timeLeft = (int) ($deadline - microtime(true));
            if ($timeLeft < 1) {
                break;
            }

            $connectTimeout = $proxy === null ? $directTimeout : max(1, (int) ($proxy['timeout'] ?? 5));
            $response = $this->sendBill($bill, $name, $proxy, min($connectTimeout, $timeLeft), min($connectTimeout + $responseTimeout, $timeLeft));

            if ($response === null) {
                continue;
            }

            if ($name === 'direct') {
                \Cache::delete(self::ROUTE_CACHE_KEY);
            } elseif ($name !== $lastRoute) {
                \Cache::set(self::ROUTE_CACHE_KEY, $name, self::ROUTE_CACHE_TTL);
            }

            return $response;
        }

        return null;
    }

    private function sendBill(array $bill, string $routeName, ?array $proxy, int $connectTimeout, int $timeout): ?array
    {
        $options = [
            CURLOPT_URL            => self::API_URL,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $bill,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $this->getConfig('token')],
        ];

        if ($proxy !== null) {
            $options[CURLOPT_PROXY] = $proxy['host'];
            $options[CURLOPT_PROXYPORT] = (int) $proxy['port'];
            $options[CURLOPT_PROXYTYPE] = ($proxy['type'] ?? '') === 'socks5' ? CURLPROXY_SOCKS5_HOSTNAME : CURLPROXY_HTTP;
            if (!empty($proxy['username'])) {
                $options[CURLOPT_PROXYUSERNAME] = $proxy['username'];
                $options[CURLOPT_PROXYPASSWORD] = $proxy['password'] ?? '';
            }
        }

        $curl = curl_init();
        curl_setopt_array($curl, $options);
        $response = json_decode((string) curl_exec($curl), true);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if (is_array($response)) {
            return $response;
        }

        log_write('payment_errors', 'PayPalych: no response via ' . $routeName . ', http ' . $httpCode . ' ' . $error);

        return null;
    }

}
