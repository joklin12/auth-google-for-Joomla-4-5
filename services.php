<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  System.auth_google_jokovlog
 * @author      Jokovlog | Joko Supriyanto | Universitas Siber Muhammadiyah
 * @copyright   Copyright (C) 2025 Jokovlog. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;

return new class implements ServiceProviderInterface
{
    public function register(Container $container)
    {
        $container->set(
            'plg_system_auth_google_jokovlog',
            function (Container $container) {
                $dispatcher = $container->get(DispatcherInterface::class);
                return new \PlgSystemAuth_google_jokovlog(
                    $dispatcher,
                    (array) \Joomla\CMS\Plugin\PluginHelper::getPlugin('system', 'auth_google_jokovlog')
                );
            }
        );
    }
};