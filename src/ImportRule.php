<?php

/**
 * Container - GLPI Plugin
 *
 * @license   GPL-3.0-or-later
 */

namespace GlpiPlugin\Container;

use Rule;
use RuleAction;
use RuleCollection;
use RuleCriteria;
use RuleImportAsset;
use RuleImportAssetCollection;

/**
 * Import rule installed by the plugin so GLPI stops creating a Computer for every Docker container.
 *
 * GLPI-Agent reports containers as virtual machines (vmtype "docker", uuid = 12-character short container ID).
 * With "Create computer for virtual machines" enabled, core Asset\VirtualMachine::createVmComputer() runs the
 * import rules on each one with itemtype "Computer" and that uuid; a refusing rule skips the Computer only (the
 * host's virtual machine row is still written, and the plugin's sync mirrors it as a Container asset).
 *
 * Real computer UUIDs are 36 characters (8-4-4-4-12 with dashes), so the pattern below never matches them.
 * The rule is moved to the top of the import rules: the default "Computer update (by uuid)" (rank 15) and
 * "Computer import (by uuid)" (rank 19) rules would otherwise match first (stop on first match).
 */
final class ImportRule
{
    public const RULE_UUID = 'plugin_container_refuse_docker_computer';
    public const RULE_NAME = 'Docker container: no Computer [container]';
    // Short (12) or full (64) hexadecimal Docker container ID. Delimiters required, flags added by core ("si").
    public const UUID_PATTERN = '/^[0-9a-f]{12}([0-9a-f]{52})?$/D'; // D: $ does not match before a trailing newline

    /**
     * Idempotent: does nothing when the rule already exists (an administrator may have edited or disabled it).
     *
     * @return bool true when the rule exists after the call
     */
    public static function install(): bool
    {
        $rule = new RuleImportAsset();
        if ($rule->getFromDBByCrit(['sub_type' => RuleImportAsset::class, 'uuid' => self::RULE_UUID])) {
            return true;
        }

        $rulesId = $rule->add([
            'sub_type'     => RuleImportAsset::class,
            'entities_id'  => 0,
            'is_recursive' => 1,
            'name'         => self::RULE_NAME,
            'description'  => 'Installed by the Container plugin: Docker containers reported as virtual machines '
                . 'become Container assets (Assets > Containers), not Computers.',
            'match'        => Rule::AND_MATCHING,
            'is_active'    => 1,
            'condition'    => 0,
            'uuid'         => self::RULE_UUID,
        ]);
        if (!is_numeric($rulesId) || (int) $rulesId <= 0) {
            return false;
        }
        $rulesId = (int) $rulesId;

        $criteria = new RuleCriteria();
        foreach (
            [
                ['itemtype', Rule::PATTERN_IS,  'Computer'],
                ['uuid',     Rule::REGEX_MATCH, self::UUID_PATTERN],
            ] as [$criterion, $condition, $pattern]
        ) {
            $criteria->add([
                'rules_id'  => $rulesId,
                'criteria'  => $criterion,
                'condition' => $condition,
                'pattern'   => $pattern,
            ]);
        }

        // "Import denied (no log)": no Computer, no refused-equipment entry.
        (new RuleAction())->add([
            'rules_id'    => $rulesId,
            'action_type' => 'assign',
            'field'       => '_inventory',
            'value'       => RuleImportAsset::RULE_ACTION_DENIED,
        ]);

        // Move before the first import rule so no default rule wins first.
        $first = (new RuleImportAsset())->find(
            ['sub_type' => RuleImportAsset::class, 'NOT' => ['id' => $rulesId]],
            ['ranking ASC'],
            1
        );
        if ($first !== []) {
            $firstId = (int) array_key_first($first);
            (new RuleImportAssetCollection())->moveRule($rulesId, $firstId, RuleCollection::MOVE_BEFORE);
        }

        return true;
    }

    /**
     * Purges the rule (criteria and actions are removed by Rule::cleanDBonPurge()).
     */
    public static function uninstall(): bool
    {
        $rule = new RuleImportAsset();
        if (!$rule->getFromDBByCrit(['sub_type' => RuleImportAsset::class, 'uuid' => self::RULE_UUID])) {
            return true;
        }

        return (bool) $rule->delete(['id' => $rule->getID()], true);
    }
}
