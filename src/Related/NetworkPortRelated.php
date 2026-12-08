<?php

namespace GlpiPlugin\Bulkinjection\Related;

use CommonDBTM;
use GlpiPlugin\Bulkinjection\Importer;
use GlpiPlugin\Bulkinjection\RowException;
use GlpiPlugin\Bulkinjection\Value;
use IPAddress;
use NetworkName;
use NetworkPort;
use NetworkPort_Vlan;

/** One network port per row, with optional IP address and VLAN. */
final class NetworkPortRelated extends AbstractRelated
{
    /** Which columns identify an existing port (Data Injection's "port unicity" option). */
    public const UNICITY = [
        'name'           => ['name'],
        'logical_number' => ['logical_number'],
        'mac'            => ['mac'],
        'name_logical'   => ['name', 'logical_number'],
        'name_mac'       => ['name', 'mac'],
        'logical_mac'    => ['logical_number', 'mac'],
        'all'            => ['name', 'logical_number', 'mac'],
    ];

    public static function key(): string
    {
        return 'networkport';
    }

    public static function label(): string
    {
        return NetworkPort::getTypeName(1);
    }

    public static function appliesTo(string $itemtype): bool
    {
        global $CFG_GLPI;
        return in_array($itemtype, $CFG_GLPI['networkport_types'] ?? [], true);
    }

    public static function unicityLabels(): array
    {
        return [
            'name'           => __('Name'),
            'logical_number' => __('Port number'),
            'mac'            => __('MAC address'),
            'name_logical'   => __('Name') . ' + ' . __('Port number'),
            'name_mac'       => __('Name') . ' + ' . __('MAC address'),
            'logical_mac'    => __('Port number') . ' + ' . __('MAC address'),
            'all'            => __('Name') . ' + ' . __('Port number') . ' + ' . __('MAC address'),
        ];
    }

    public function fields(string $itemtype): array
    {
        return [
            'name'           => self::spec('name', __('Name'), 'string', null, 255),
            'logical_number' => self::spec('logical_number', __('Port number'), 'int'),
            'mac'            => self::spec('mac', __('MAC address'), 'mac'),
            'comment'        => self::spec('comment', __('Comments'), 'text'),
            'ip'             => self::spec('ip', __('IP address'), 'ip'),
            'vlans_id'       => self::spec('vlans_id', __('VLAN'), 'dropdown', 'Vlan'),
        ];
    }

    public function apply(CommonDBTM $primary, array $values, Importer $ctx): string
    {
        $ip   = $values['ip'] ?? null;
        $vlan = $values['vlans_id'] ?? null;
        $port = array_diff_key($values, ['ip' => 1, 'vlans_id' => 1]);
        if (!$port) {
            throw new RowException(__('A network port needs at least a name, a number or a MAC address', 'bulkinjection'));
        }

        $item  = ['itemtype' => $primary::class, 'items_id' => $primary->getID()];
        $cols  = self::UNICITY[$ctx->option('port_unicity')] ?? self::UNICITY['name'];
        $where = $item;
        $uses  = 0;
        foreach ($cols as $c) {
            if (isset($port[$c])) {
                $where[$c] = $port[$c];
                $uses++;
            }
        }

        $np = new NetworkPort();
        $found = $uses ? $np->find($where, [], 1) : [];
        if ($found) {
            $id = (int) key($found);
            $np->getFromDB($id);
            $changes = [];
            foreach ($port as $f => $v) {
                if (!Value::same($np->fields[$f], $v)) {
                    $changes[$f] = $v;
                }
            }
            if ($changes && !$np->update(['id' => $id] + $changes)) {
                throw new RowException($ctx->drainMessages() ?: 'NetworkPort: update refused');
            }
            $outcome = $changes ? 'updated' : 'unchanged';
        } else {
            $id = $np->add($item + $port + [
                'entities_id'        => $primary->fields['entities_id'] ?? 0,
                'is_recursive'       => $primary->fields['is_recursive'] ?? 0,
                'instantiation_type' => 'NetworkPortEthernet',
                '_create_children'   => 1,
            ]);
            if (!$id) {
                throw new RowException($ctx->drainMessages() ?: 'NetworkPort: creation refused');
            }
            $outcome = 'created';
        }
        $ctx->drainMessages();

        if ($ip !== null) {
            $this->ensureIp((int) $id, $ip, (int) ($primary->fields['entities_id'] ?? 0), $ctx);
        }
        if ($vlan !== null) {
            $this->upsert(NetworkPort_Vlan::class, ['networkports_id' => $id, 'vlans_id' => $vlan], ['tagged' => 0], $ctx);
        }
        return $outcome;
    }

    private function ensureIp(int $portId, string $ip, int $entity, Importer $ctx): void
    {
        $nn    = new NetworkName();
        $found = $nn->find(['itemtype' => 'NetworkPort', 'items_id' => $portId], [], 1);
        $nnId  = $found ? (int) key($found) : (int) $nn->add([
            'itemtype' => 'NetworkPort', 'items_id' => $portId, 'entities_id' => $entity, 'name' => '',
        ]);
        if (!$nnId) {
            throw new RowException($ctx->drainMessages() ?: 'NetworkName: creation refused');
        }
        $this->upsert(IPAddress::class, ['itemtype' => 'NetworkName', 'items_id' => $nnId, 'name' => $ip], [
            'entities_id' => $entity,
        ], $ctx);
    }
}
