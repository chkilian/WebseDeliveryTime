<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Storefront;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Webse\DeliveryTime\Service\DeliveryTimeService;

/**
 * Twig-Funktion webse_delivery_vacation(context): der Urlaub, dessen Hinweis heute im Shop steht, oder
 * null. Der Hinweis steht ab „Hinweis ab“, sonst ab dem ersten Tag ohne Versand, bis zum letzten
 * Urlaubstag. Texte aus dem Urlaub in der Sprache des Kontexts (mit Rückfall über die Sprachkette);
 * leer heißt: die Templates nehmen die Textbausteine webseDeliveryTime.vacationNotice(Product).
 */
class VacationNoticeExtension extends AbstractExtension
{
    /** @var array<string, ?array<string, mixed>> */
    private array $cache = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly DeliveryTimeService $service,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('webse_delivery_vacation', $this->notice(...))];
    }

    /**
     * @return ?array{from: \DateTimeImmutable, to: \DateTimeImmutable, shipFrom: \DateTimeImmutable, noticeText: string, productNote: string}
     */
    public function notice(?SalesChannelContext $context): ?array
    {
        if ($context === null) {
            return null;
        }

        $salesChannelId = $context->getSalesChannelId();
        $languages = array_values(array_unique($context->getLanguageIdChain()));
        $key = $salesChannelId . '|' . implode(',', $languages);
        if (\array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        $timezone = $this->service->settings($salesChannelId)['timezone'];
        $today = (new \DateTimeImmutable('now', $timezone))->format('Y-m-d');

        $rows = $this->connection->fetchAllAssociative(
            'SELECT `id`, `date_from`, `date_to`, `last_shipping_date`, `notice_from`
               FROM `webse_delivery_vacation`
              WHERE `active` = 1
                AND `date_to` >= :today
                AND (`sales_channel_id` IS NULL OR `sales_channel_id` = :channel)
              ORDER BY `date_from` ASC',
            ['today' => $today, 'channel' => Uuid::fromHexToBytes($salesChannelId)],
        );

        foreach ($rows as $row) {
            $from = substr((string) $row['date_from'], 0, 10);
            $to = substr((string) $row['date_to'], 0, 10);
            $blockedFrom = $from;
            if ($row['last_shipping_date'] !== null) {
                $afterLast = (new \DateTimeImmutable(substr((string) $row['last_shipping_date'], 0, 10)))->modify('+1 day')->format('Y-m-d');
                $blockedFrom = min($from, $afterLast);
            }
            $noticeFrom = $row['notice_from'] !== null ? substr((string) $row['notice_from'], 0, 10) : $blockedFrom;
            if ($noticeFrom > $today) {
                continue;
            }

            $texts = $this->texts((string) $row['id'], $languages);
            // Mittags, damit format_date in keiner Zeitzone auf den Vortag rutscht.
            $toDate = new \DateTimeImmutable($to . ' 12:00', $timezone);

            return $this->cache[$key] = [
                'from' => new \DateTimeImmutable($blockedFrom . ' 12:00', $timezone),
                'to' => $toDate,
                'shipFrom' => $this->service->nextShippingDay($salesChannelId, $toDate)->setTime(12, 0),
                'noticeText' => $texts['notice_text'],
                'productNote' => $texts['product_note'],
            ];
        }

        return $this->cache[$key] = null;
    }

    /**
     * Erster nicht leerer Text je Feld in der Reihenfolge der Sprachkette.
     *
     * @param list<string> $languages
     *
     * @return array{notice_text: string, product_note: string}
     */
    private function texts(string $vacationId, array $languages): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`language_id`)) AS `language`, `notice_text`, `product_note`
               FROM `webse_delivery_vacation_translation`
              WHERE `webse_delivery_vacation_id` = :id AND `language_id` IN (:languages)',
            ['id' => $vacationId, 'languages' => Uuid::fromHexToBytesList($languages)],
            ['languages' => ArrayParameterType::BINARY],
        );

        $byLanguage = [];
        foreach ($rows as $row) {
            $byLanguage[(string) $row['language']] = $row;
        }

        $result = ['notice_text' => '', 'product_note' => ''];
        foreach (array_keys($result) as $field) {
            foreach ($languages as $language) {
                $value = trim((string) ($byLanguage[strtolower($language)][$field] ?? ''));
                if ($value !== '') {
                    $result[$field] = $value;
                    break;
                }
            }
        }

        return $result;
    }
}
