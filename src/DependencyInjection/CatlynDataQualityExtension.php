<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\DependencyInjection;

use Catlyn\DataQualityBundle\Message\RecalculateObjects;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

final class CatlynDataQualityExtension extends Extension implements PrependExtensionInterface
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);
        foreach ($config as $key => $value) {
            $container->setParameter('catlyn_data_quality.'.$key, $value);
        }

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../../config'));
        $loader->load('services.yaml');
    }

    public function prepend(ContainerBuilder $container): void
    {
        $configs = $container->getExtensionConfig('catlyn_data_quality');
        $dsn = 'doctrine://default?queue_name=catlyn_data_quality';
        foreach ($configs as $c) {
            $dsn = $c['transport_dsn'] ?? $dsn;
        }

        $container->prependExtensionConfig('framework', [
            'messenger' => [
                'transports' => [
                    'catlyn_data_quality' => ['dsn' => $dsn, 'retry_strategy' => ['max_retries' => 3, 'delay' => 5000, 'multiplier' => 3]],
                ],
                'routing' => [RecalculateObjects::class => 'catlyn_data_quality'],
            ],
        ]);

        if ($container->hasExtension('doctrine_migrations')) {
            $container->prependExtensionConfig('doctrine_migrations', [
                'migrations_paths' => ['Catlyn\\DataQualityBundle\\Migrations' => \dirname(__DIR__).'/Migrations'],
            ]);
        }
    }
}
