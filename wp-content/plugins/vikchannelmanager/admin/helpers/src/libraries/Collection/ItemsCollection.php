<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Collection;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Class used to wrap a collection of items.
 * 
 * @see \IteratorAggregate
 * 
 * @since 1.9.27
 */
class ItemsCollection implements \IteratorAggregate, \ArrayAccess, \Countable, \JsonSerializable
{
    /** @var Item[] */
    protected $items = [];

    /**
     * Class constructor.
     * 
     * @param  Item[]  $items  An array of items to register.
     */
    public function __construct(array $items = [])
    {
        $this->merge($items);
    }

    /**
     * Registers the specified item within the collection.
     * 
     * @param   Item  $item  The item to add.
     * 
     * @return  self  This object to support chaining.
     */
    public function add(Item $item)
    {
        $this->items[] = $item;

        return $this;
    }

    /**
     * Merges the specified items with the existing collection.
     * 
     * @param   ItemsCollection|Item[]  $items
     * 
     * @return  static
     */
    public function merge($items)
    {
        foreach ($items as $item) {
            if ($item instanceof Item) {
                $this->add($item);
            }
        }

        return $this;
    }

    /**
     * Filters the items in the collection according to the provided search query.
     * 
     * @param   CollectionFilter   $filter  The search query.
     * 
     * @return  ObjectsCollection  A new collection with the matching items.
     */
    public function filter(CollectionFilter $filter)
    {
        // create a new collection with the same class as the current one
        $collection = clone $this;

        // reset filtered items
        $collection->items = [];

        foreach ($this->items as $item) {
            if ($filter->match($item)) {
                // matching item, register it within the new collection
                $collection->add($item);
            }
        }

        return $collection;
    }

    /**
     * Extracts a slice of the collection.
     * 
     * @param   int       $start   The offset position.
     * @param   int|null  $limit   The number of elements. Null to take all the items
     *                             placed after the specified position.
     * 
     * @return  ObjectsCollection  A new collection with the matching items.
     */
    public function slice(int $start, ?int $limit = null)
    {
        // create a new collection with the same class as the current one
        $collection = clone $this;

        // reset filtered items
        $collection->items = [];

        // add the matching items to the collection
        return $collection->merge(array_slice($this->items, $start, $limit));
    }

    /**
     * Checks whether the collection contains at least an item.
     * 
     * @return  bool
     */
    public function some()
    {
        return count($this->items) > 0;
    }

    /**
     * Checks whether the collection contains no items.
     * 
     * @return  bool
     */
    public function none()
    {
        return count($this->items) === 0;
    }

    /**
     * Returns the internal array of items.
     * 
     * @return  Item[]
     */
    public function asArray()
    {
        return $this->items;
    }

    /**
     * Sorts the items in the collection according to the provided methods.
     * 
     * @param   mixed  $sort  Either an array of methods or a CollectionSorter instance.
     * 
     * @return  self   This object to support chaining.
     */
    public function sort($sort)
    {
        if (!is_array($sort)) {
            $sort = [$sort];
        }

        usort($this->items, function($a, $b) use ($sort) {
            // scan all the specified sort methods
            foreach ($sort as $method) {
                if (!$method instanceof CollectionSorter) {
                    throw new \InvalidArgumentException('The specified collection sorter is not a valid instance');
                }

                $factor = $method->compare($a, $b);

                if ($factor !== 0) {
                    // we have a difference between the 2 elements
                    return $factor;
                }

                // no differences between the 2 elements, proceed to the next sorting method
            }

            // no differences
            return 0;
        });

        return $this;
    }

    /**
     * @inheritDoc
     * 
     * @see \Countable
     */
    #[\ReturnTypeWillChange]
    public function count()
    {
        return count($this->items);
    }

    /**
     * @inheritDoc
     * 
     * @see \IteratorAggregate
     */
    #[\ReturnTypeWillChange]
    public function getIterator()
    {
        return new \ArrayIterator($this->items);
    }

    /**
     * @inheritDoc
     * 
     * @see \JsonSerializable
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize()
    {
        return $this->items;
    }

    /**
     * @inheritDoc
     *
     * @see \ArrayAccess
     */
    #[\ReturnTypeWillChange]
    public function offsetExists($offset)
    {
        return isset($this->items[$offset]);
    }

    /**
     * @inheritDoc
     *
     * @see \ArrayAccess
     */
    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $this->items[$offset];
    }

    /**
     * @inheritDoc
     *
     * @see \ArrayAccess
     */
    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value)
    {
        throw new \BadMethodCallException('You cannot alter the items of a collection');
    }

    /**
     * @inheritDoc
     *
     * @see \ArrayAccess
     */
    #[\ReturnTypeWillChange]
    public function offsetUnset($offset)
    {
        throw new \BadMethodCallException('You cannot unset the items from a collection');
    }
}
