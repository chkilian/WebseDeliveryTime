<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Production;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Kundenmail zum Bestellstatus „In Fertigung“: Mail-Template-Typ, Mail-Vorlage (de/en) und Flow
 * „Bestellstatus wechselt zu In Fertigung → E-Mail senden“. Feste IDs, damit Installation und Update
 * dieselben Datensätze treffen. Vorlage und Flow werden nur angelegt, wenn es sie noch nicht gibt:
 * Änderungen des Händlers bleiben bei Updates erhalten.
 */
class ProductionMailInstaller
{
    private const TYPE_ID = 'webse-delivery-time.mail-type.in-production';
    private const TEMPLATE_ID = 'webse-delivery-time.mail-template.in-production';
    private const FLOW_ID = 'webse-delivery-time.flow.order-in-production';
    private const SEQUENCE_ID = 'webse-delivery-time.flow.order-in-production.mail';
    /** Flow des Zwischenstands mit Lieferstatus „In Fertigung“ (nur Entwicklung), wird entfernt. */
    private const OLD_FLOW_ID = 'webse-delivery-time.flow.in-production';

    /**
     * MD5 früher ausgelieferter Standardtexte (HTML und Text, de/en). Steht in der Datenbank noch so ein
     * unveränderter Text, ersetzt ihn das Update durch den aktuellen; geänderte Texte bleiben.
     */
    private const OLD_CONTENT_MD5 = [
        '5a17d169dcbf18855479acec9f5f229e', '2d5d2b5271c9868bc22d68d1951d5f61',
        '6fc08d9acb535cab902f9e597ca6410d', '057545d204d5988bf5e9946c37f5a648',
        // 3d3a315: Artikelliste mit Generator-Fehler („Cannot rewind a generator“)
        'a81af72a988aa5d51e1026c4c33e00a5', 'b9ffd5d9229164276cf4c77777d9ab6f',
        '23c0b26c3de8f8ffd923f0f1ca0c2d01', '16cb34e1d69a0fdf1df968405888a754',
        // b8ff66f: ohne Hinweis auf Versandkosten der Teillieferung
        '541f7338e302f9752bec4b2ebdc8e685', '4f9258c5f257cdeb52d3d3c6fb245ca4',
        '916d124e7770660b35e2853b9e90938b', '927cf1646e5c72266bd6f9e92980ab57',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly EntityRepository $typeRepository,
        private readonly EntityRepository $templateRepository,
        private readonly EntityRepository $flowRepository,
    ) {
    }

    public function install(Context $context): void
    {
        $languages = $this->languages();
        $typeId = Uuid::fromStringToHex(self::TYPE_ID);
        $templateId = Uuid::fromStringToHex(self::TEMPLATE_ID);
        $flowId = Uuid::fromStringToHex(self::FLOW_ID);

        $this->typeRepository->upsert([[
            'id' => $typeId,
            'technicalName' => ProductionState::MAIL_TYPE,
            'availableEntities' => ['order' => 'order', 'salesChannel' => 'sales_channel'],
            'translations' => $this->translate($languages, [
                'de' => ['name' => 'Bestellstatus: In Fertigung'],
                'en' => ['name' => 'Order state: In production'],
            ]),
        ]], $context);

        if ($this->exists($this->templateRepository, $templateId, $context)) {
            $this->refreshUnchangedContent($templateId, $languages);
        } else {
            $this->templateRepository->create([[
                'id' => $templateId,
                'mailTemplateTypeId' => $typeId,
                'systemDefault' => false,
                'translations' => $this->translate($languages, [
                    'de' => [
                        'subject' => 'Ihre Bestellung {{ order.orderNumber }} wird gefertigt',
                        'description' => 'Bestellstatus „In Fertigung“ (Webse Lieferzeit & Urlaub)',
                        'senderName' => '{{ salesChannel.translated.name }}',
                        'contentHtml' => self::HTML_DE,
                        'contentPlain' => self::PLAIN_DE,
                    ],
                    'en' => [
                        'subject' => 'Your order {{ order.orderNumber }} is being made',
                        'description' => 'Order state “In production” (Webse Delivery time & vacation)',
                        'senderName' => '{{ salesChannel.translated.name }}',
                        'contentHtml' => self::HTML_EN,
                        'contentPlain' => self::PLAIN_EN,
                    ],
                ]),
            ]], $context);
        }

        $oldFlowId = Uuid::fromStringToHex(self::OLD_FLOW_ID);
        if ($this->exists($this->flowRepository, $oldFlowId, $context)) {
            $this->flowRepository->delete([['id' => $oldFlowId]], $context);
        }

        if (!$this->exists($this->flowRepository, $flowId, $context)) {
            $this->flowRepository->create([[
                'id' => $flowId,
                'name' => 'Bestellstatus „In Fertigung“: Kundenmail (Webse)',
                'eventName' => ProductionState::EVENT,
                'priority' => 1,
                'active' => true,
                'sequences' => [[
                    'id' => Uuid::fromStringToHex(self::SEQUENCE_ID),
                    'actionName' => 'action.mail.send',
                    'config' => [
                        'mailTemplateId' => $templateId,
                        'documentTypeIds' => [],
                        'recipient' => ['type' => 'default', 'data' => []],
                    ],
                    'position' => 1,
                    'displayGroup' => 1,
                    'trueCase' => false,
                ]],
            ]], $context);
        }
    }

    /**
     * Deinstallation ohne „Daten behalten“: Flow, Vorlage und Typ entfernen. Der Status selbst bleibt,
     * weil Lieferungen auf ihn zeigen können.
     */
    public function uninstall(Context $context): void
    {
        $this->flowRepository->delete([['id' => Uuid::fromStringToHex(self::FLOW_ID)]], $context);
        $this->templateRepository->delete([['id' => Uuid::fromStringToHex(self::TEMPLATE_ID)]], $context);
        $this->typeRepository->delete([['id' => Uuid::fromStringToHex(self::TYPE_ID)]], $context);
    }

    /**
     * @param array<string, 'de'|'en'> $languages
     */
    private function refreshUnchangedContent(string $templateId, array $languages): void
    {
        foreach ($languages as $languageId => $language) {
            $this->connection->executeStatement(
                'UPDATE `mail_template_translation`
                    SET `content_html` = :html, `content_plain` = :plain, `updated_at` = NOW(3)
                  WHERE `mail_template_id` = :template AND `language_id` = :language
                    AND MD5(`content_html`) IN (:old) AND MD5(`content_plain`) IN (:old)',
                [
                    'html' => $language === 'de' ? self::HTML_DE : self::HTML_EN,
                    'plain' => $language === 'de' ? self::PLAIN_DE : self::PLAIN_EN,
                    'template' => Uuid::fromHexToBytes($templateId),
                    'language' => Uuid::fromHexToBytes($languageId),
                    'old' => self::OLD_CONTENT_MD5,
                ],
                ['old' => ArrayParameterType::STRING],
            );
        }
    }

    private function exists(EntityRepository $repository, string $id, Context $context): bool
    {
        return $repository->searchIds(new Criteria([$id]), $context)->getTotal() > 0;
    }

    /**
     * Sprach-IDs: Systemsprache bekommt Englisch, außer sie ist Deutsch; jede deutsche Sprache bekommt Deutsch.
     *
     * @return array<string, 'de'|'en'>
     */
    private function languages(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`language`.`id`)) AS `id`, `locale`.`code` AS `code`
               FROM `language` JOIN `locale` ON `locale`.`id` = `language`.`locale_id`',
        );

        $languages = [];
        foreach ($rows as $row) {
            $id = (string) $row['id'];
            $german = str_starts_with((string) $row['code'], 'de-');
            if ($german) {
                $languages[$id] = 'de';
            } elseif ($id === Defaults::LANGUAGE_SYSTEM || str_starts_with((string) $row['code'], 'en-')) {
                $languages[$id] = 'en';
            }
        }
        $languages[Defaults::LANGUAGE_SYSTEM] ??= 'en';

        return $languages;
    }

    /**
     * @param array<string, 'de'|'en'> $languages
     * @param array{de: array<string, string>, en: array<string, string>} $texts
     *
     * @return list<array<string, string>>
     */
    private function translate(array $languages, array $texts): array
    {
        $translations = [];
        foreach ($languages as $languageId => $language) {
            $translations[] = ['languageId' => $languageId] + $texts[$language];
        }

        return $translations;
    }

    private const HTML_DE = <<<'TWIG'
{% set delivery = order.deliveries.first %}
{% set shipFrom = delivery.customFields.webse_delivery_ship_from ?? null %}
{% set productionEnd = delivery.customFields.webse_delivery_production_end ?? null %}
{% set products = (order.lineItems ? order.lineItems.elements : [])|filter(item => item.type == 'product') %}
{% set mixed = products|filter(item => item.payload.customFields.webse_delivery_manufacturing|default(false))|length > 0
    and products|filter(item => not item.payload.customFields.webse_delivery_manufacturing|default(false))|length > 0 %}
<div style="font-family:arial; font-size:12px;">
    <p>
        {{ order.orderCustomer.salutation.translated.letterName }} {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},<br>
        <br>
        vielen Dank für Ihre Bestellung {{ order.orderNumber }} vom {{ order.orderDateTime|format_datetime('medium', 'none', locale='de-DE') }}.
        Sie enthält Artikel, die wir eigens für Sie anfertigen. Ihre Bestellung ist jetzt in Fertigung.<br>
        <br>
        {% if shipFrom %}
            <strong>Voraussichtlicher Versand:</strong>
            {% if productionEnd and productionEnd != shipFrom %}{{ shipFrom|date('d.m.Y') }} bis {{ productionEnd|date('d.m.Y') }}{% else %}{{ shipFrom|date('d.m.Y') }}{% endif %}<br>
        {% endif %}
        {% if delivery.shippingDateEarliest %}
            <strong>Voraussichtliche Lieferung:</strong>
            {% if delivery.shippingDateLatest and delivery.shippingDateLatest|date('Y-m-d') != delivery.shippingDateEarliest|date('Y-m-d') %}{{ delivery.shippingDateEarliest|date('d.m.Y') }} bis {{ delivery.shippingDateLatest|date('d.m.Y') }}{% else %}{{ delivery.shippingDateEarliest|date('d.m.Y') }}{% endif %}<br>
        {% endif %}
        <br>
        <strong>Ihre Artikel:</strong><br>
        {% for lineItem in products %}
            {{ lineItem.quantity }} × {{ lineItem.label }}: {% if lineItem.payload.customFields.webse_delivery_manufacturing|default(false) %}wird für Sie gefertigt{% else %}sofort lieferbar{% endif %}<br>
        {% endfor %}
        {% if mixed %}
            <br>
            Möchten Sie die sofort lieferbaren Artikel vorab erhalten? Antworten Sie einfach auf diese E-Mail. Für die Teillieferung können zusätzliche Versandkosten anfallen, die wir Ihnen vorher mitteilen. Sonst senden wir Ihnen alles zusammen in einem Paket.<br>
        {% endif %}
        <br>
        Sobald Ihre Bestellung unterwegs ist, erhalten Sie eine weitere Nachricht.<br>
        <br>
        Den aktuellen Status Ihrer Bestellung können Sie jederzeit auf unserer Webseite im Bereich „Mein Konto“ → „Meine Bestellungen“ abrufen:
        {{ rawUrl('frontend.account.order.single.page', { 'deepLinkCode': order.deepLinkCode }, salesChannel.domains|first.url) }}
    </p>
</div>
TWIG;

    private const PLAIN_DE = <<<'TWIG'
{% set delivery = order.deliveries.first %}
{% set shipFrom = delivery.customFields.webse_delivery_ship_from ?? null %}
{% set productionEnd = delivery.customFields.webse_delivery_production_end ?? null %}
{% set products = (order.lineItems ? order.lineItems.elements : [])|filter(item => item.type == 'product') %}
{% set mixed = products|filter(item => item.payload.customFields.webse_delivery_manufacturing|default(false))|length > 0
    and products|filter(item => not item.payload.customFields.webse_delivery_manufacturing|default(false))|length > 0 %}
{{ order.orderCustomer.salutation.translated.letterName }} {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},

vielen Dank für Ihre Bestellung {{ order.orderNumber }} vom {{ order.orderDateTime|format_datetime('medium', 'none', locale='de-DE') }}.
Sie enthält Artikel, die wir eigens für Sie anfertigen. Ihre Bestellung ist jetzt in Fertigung.

{% if shipFrom %}Voraussichtlicher Versand: {{ shipFrom|date('d.m.Y') }}{% if productionEnd and productionEnd != shipFrom %} bis {{ productionEnd|date('d.m.Y') }}{% endif %}{{ "\n" }}{% endif %}
{% if delivery.shippingDateEarliest %}Voraussichtliche Lieferung: {{ delivery.shippingDateEarliest|date('d.m.Y') }}{% if delivery.shippingDateLatest and delivery.shippingDateLatest|date('Y-m-d') != delivery.shippingDateEarliest|date('Y-m-d') %} bis {{ delivery.shippingDateLatest|date('d.m.Y') }}{% endif %}{{ "\n" }}{% endif %}

Ihre Artikel:
{% for lineItem in products %}{{ lineItem.quantity }} × {{ lineItem.label }}: {% if lineItem.payload.customFields.webse_delivery_manufacturing|default(false) %}wird für Sie gefertigt{% else %}sofort lieferbar{% endif %}{{ "\n" }}{% endfor %}
{% if mixed %}{{ "\n" }}Möchten Sie die sofort lieferbaren Artikel vorab erhalten? Antworten Sie einfach auf diese E-Mail. Für die Teillieferung können zusätzliche Versandkosten anfallen, die wir Ihnen vorher mitteilen. Sonst senden wir Ihnen alles zusammen in einem Paket.{{ "\n\n" }}{% endif %}
Sobald Ihre Bestellung unterwegs ist, erhalten Sie eine weitere Nachricht.

Den aktuellen Status Ihrer Bestellung können Sie jederzeit auf unserer Webseite im Bereich „Mein Konto“ → „Meine Bestellungen“ abrufen:
{{ rawUrl('frontend.account.order.single.page', { 'deepLinkCode': order.deepLinkCode }, salesChannel.domains|first.url) }}
TWIG;

    private const HTML_EN = <<<'TWIG'
{% set delivery = order.deliveries.first %}
{% set shipFrom = delivery.customFields.webse_delivery_ship_from ?? null %}
{% set productionEnd = delivery.customFields.webse_delivery_production_end ?? null %}
{% set products = (order.lineItems ? order.lineItems.elements : [])|filter(item => item.type == 'product') %}
{% set mixed = products|filter(item => item.payload.customFields.webse_delivery_manufacturing|default(false))|length > 0
    and products|filter(item => not item.payload.customFields.webse_delivery_manufacturing|default(false))|length > 0 %}
<div style="font-family:arial; font-size:12px;">
    <p>
        {{ order.orderCustomer.salutation.translated.letterName }} {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},<br>
        <br>
        thank you for your order {{ order.orderNumber }} placed on {{ order.orderDateTime|format_datetime('medium', 'none', locale='en-GB') }}.
        It contains items we make especially for you. Your order is now in production.<br>
        <br>
        {% if shipFrom %}
            <strong>Expected shipping:</strong>
            {% if productionEnd and productionEnd != shipFrom %}{{ shipFrom|date('d/m/Y') }} to {{ productionEnd|date('d/m/Y') }}{% else %}{{ shipFrom|date('d/m/Y') }}{% endif %}<br>
        {% endif %}
        {% if delivery.shippingDateEarliest %}
            <strong>Expected delivery:</strong>
            {% if delivery.shippingDateLatest and delivery.shippingDateLatest|date('Y-m-d') != delivery.shippingDateEarliest|date('Y-m-d') %}{{ delivery.shippingDateEarliest|date('d/m/Y') }} to {{ delivery.shippingDateLatest|date('d/m/Y') }}{% else %}{{ delivery.shippingDateEarliest|date('d/m/Y') }}{% endif %}<br>
        {% endif %}
        <br>
        <strong>Your items:</strong><br>
        {% for lineItem in products %}
            {{ lineItem.quantity }} × {{ lineItem.label }}: {% if lineItem.payload.customFields.webse_delivery_manufacturing|default(false) %}made for you{% else %}available immediately{% endif %}<br>
        {% endfor %}
        {% if mixed %}
            <br>
            Would you like to receive the items that are available immediately in advance? Simply reply to this email. A partial delivery may incur additional shipping costs, which we will tell you beforehand. Otherwise we will send everything together in one parcel.<br>
        {% endif %}
        <br>
        We will send you another message as soon as your order is on its way.<br>
        <br>
        You can check the current status of your order on our website under "My account" → "My orders" at any time:
        {{ rawUrl('frontend.account.order.single.page', { 'deepLinkCode': order.deepLinkCode }, salesChannel.domains|first.url) }}
    </p>
</div>
TWIG;

    private const PLAIN_EN = <<<'TWIG'
{% set delivery = order.deliveries.first %}
{% set shipFrom = delivery.customFields.webse_delivery_ship_from ?? null %}
{% set productionEnd = delivery.customFields.webse_delivery_production_end ?? null %}
{% set products = (order.lineItems ? order.lineItems.elements : [])|filter(item => item.type == 'product') %}
{% set mixed = products|filter(item => item.payload.customFields.webse_delivery_manufacturing|default(false))|length > 0
    and products|filter(item => not item.payload.customFields.webse_delivery_manufacturing|default(false))|length > 0 %}
{{ order.orderCustomer.salutation.translated.letterName }} {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},

thank you for your order {{ order.orderNumber }} placed on {{ order.orderDateTime|format_datetime('medium', 'none', locale='en-GB') }}.
It contains items we make especially for you. Your order is now in production.

{% if shipFrom %}Expected shipping: {{ shipFrom|date('d/m/Y') }}{% if productionEnd and productionEnd != shipFrom %} to {{ productionEnd|date('d/m/Y') }}{% endif %}{{ "\n" }}{% endif %}
{% if delivery.shippingDateEarliest %}Expected delivery: {{ delivery.shippingDateEarliest|date('d/m/Y') }}{% if delivery.shippingDateLatest and delivery.shippingDateLatest|date('Y-m-d') != delivery.shippingDateEarliest|date('Y-m-d') %} to {{ delivery.shippingDateLatest|date('d/m/Y') }}{% endif %}{{ "\n" }}{% endif %}

Your items:
{% for lineItem in products %}{{ lineItem.quantity }} × {{ lineItem.label }}: {% if lineItem.payload.customFields.webse_delivery_manufacturing|default(false) %}made for you{% else %}available immediately{% endif %}{{ "\n" }}{% endfor %}
{% if mixed %}{{ "\n" }}Would you like to receive the items that are available immediately in advance? Simply reply to this email. A partial delivery may incur additional shipping costs, which we will tell you beforehand. Otherwise we will send everything together in one parcel.{{ "\n\n" }}{% endif %}
We will send you another message as soon as your order is on its way.

You can check the current status of your order on our website under "My account" → "My orders" at any time:
{{ rawUrl('frontend.account.order.single.page', { 'deepLinkCode': order.deepLinkCode }, salesChannel.domains|first.url) }}
TWIG;
}
