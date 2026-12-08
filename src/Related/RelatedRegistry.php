<?php

namespace GlpiPlugin\Bulkinjection\Related;

/** All related-table handlers. Other plugins can add theirs through the bulkinjection_populate hook. */
final class RelatedRegistry
{
    /** @var array<string, RelatedInterface> */
    private static array $handlers = [];
    private static bool $booted = false;

    public static function register(RelatedInterface $handler): void
    {
        self::$handlers[$handler::key()] = $handler;
    }

    /** @return array<string, RelatedInterface> */
    public static function all(): array
    {
        if (!self::$booted) {
            self::$booted = true;
            foreach ([
                InfocomRelated::class, NetworkPortRelated::class, ContractLinkRelated::class,
                SoftwareVersionRelated::class, SoftwareLicenseLinkRelated::class, OperatingSystemRelated::class,
                VirtualMachineRelated::class, NotepadRelated::class, UserEmailRelated::class,
                GroupUserRelated::class, ProfileUserRelated::class, ContactSupplierRelated::class,
                ContractSupplierRelated::class, MorefieldsRelated::class,
            ] as $class) {
                self::register(new $class());
            }
            \GlpiPlugin\Bulkinjection\Populate::run();
        }
        return self::$handlers;
    }

    public static function get(string $key): ?RelatedInterface
    {
        return self::all()[$key] ?? null;
    }

    /** @return array<string, RelatedInterface> handlers that make sense for $itemtype */
    public static function forItemtype(string $itemtype): array
    {
        return array_filter(self::all(), static fn(RelatedInterface $h) => $h::appliesTo($itemtype));
    }
}
