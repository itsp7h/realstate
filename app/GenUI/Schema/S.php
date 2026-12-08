<?php

namespace App\GenUI\Schema;

/** Terse constructors for the schema DSL: S::obj([...]), S::str()->max(80), … */
final class S
{
    public static function str(int $max = 500): StringNode
    {
        return (new StringNode)->max($max);
    }

    public static function text(int $max = 4000): StringNode
    {
        return (new StringNode)->max($max)->multiline();
    }

    public static function id(): StringNode
    {
        return (new StringNode)->format('id');
    }

    public static function date(): StringNode
    {
        return (new StringNode)->max(10)->format('date');
    }

    public static function int(?int $min = null, ?int $max = null): IntegerNode
    {
        return new IntegerNode($min, $max);
    }

    public static function num(?float $min = null, ?float $max = null): NumberNode
    {
        return new NumberNode($min, $max);
    }

    public static function bool(): BooleanNode
    {
        return new BooleanNode;
    }

    /** @param list<string|int> $values */
    public static function enum(array $values): EnumNode
    {
        return new EnumNode($values);
    }

    public static function arr(Node $items, int $max = 100): ArrayNode
    {
        return new ArrayNode($items, $max);
    }

    /**
     * @param  array<string, Node>  $props
     * @param  list<string>  $required
     */
    public static function obj(array $props = [], array $required = []): ObjectNode
    {
        return new ObjectNode($props, $required);
    }

    public static function map(Node $values, int $max = 50): MapNode
    {
        return new MapNode($values, $max);
    }

    /** @param array<string, Node> $branches */
    public static function oneOf(array $branches, ?callable $resolver = null): UnionNode
    {
        return new UnionNode($branches, $resolver);
    }

    public static function scalar(int $maxString = 1000): ScalarNode
    {
        return new ScalarNode($maxString);
    }
}
