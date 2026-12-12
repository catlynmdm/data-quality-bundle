<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\DependencyInjection;

use Catlyn\DataQualityBundle\EventListener\DataObjectListener;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('catlyn_data_quality');
        $tree->getRootNode()
            ->children()
                ->enumNode('recalculate_on_save')
                    ->values([DataObjectListener::MODE_SYNC, DataObjectListener::MODE_ASYNC, DataObjectListener::MODE_OFF])
                    ->defaultValue(DataObjectListener::MODE_SYNC)
                    ->info('sync: score in the save request (a few ms). async: queue it. off: only via command.')
                ->end()
                ->booleanNode('enforce_publish_threshold')->defaultTrue()
                    ->info('Global switch for the per-profile "block publishing" setting.')->end()
                ->booleanNode('enforce_in_cli')->defaultFalse()
                    ->info('Also block publishing in console commands and workers (imports).')->end()
                ->integerNode('batch_size')->defaultValue(200)->min(10)->max(5000)->end()
                ->integerNode('sync_recalculate_limit')->defaultValue(1000)->min(0)
                    ->info('"Recalculate now" in the UI runs inline up to this many objects, otherwise it queues.')->end()
                ->integerNode('snapshot_retention_days')->defaultValue(365)->min(7)->end()
                ->scalarNode('transport_dsn')->defaultValue('doctrine://default?queue_name=catlyn_data_quality')->end()
                ->scalarNode('object_url_template')->defaultNull()
                    ->info('Link used for objects outside the classic admin, e.g. "/app/products/{id}". Null opens the classic admin.')->end()
            ->end();

        return $tree;
    }
}
