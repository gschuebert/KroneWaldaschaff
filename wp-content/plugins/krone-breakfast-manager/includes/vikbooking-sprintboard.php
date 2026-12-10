<?php

defined('ABSPATH') || exit;

/**
 * Extends the VikBooking sprint-board driver with the settings used by this plugin.
 * This file is returned through VikBooking's public onLoadTaskManagerDrivers filter.
 */
if (!class_exists('VBOTaskDriverSprintboard') && class_exists('VBOTaskDriveraware')) {
    class VBOTaskDriverSprintboard extends VBOTaskDriveraware
    {
        use VBOTaskDriverParamsVisibility;
        use VBOTaskDriverParamsDefault;

        public function getID()
        {
            return 'sprintboard';
        }

        public function getName()
        {
            return JText::_('VBO_TASK_DRIVER_SPRINTBOARD');
        }

        public function getIcon()
        {
            return VikBookingIcons::i('running');
        }

        public function getParams()
        {
            $operators = [];
            if (class_exists('VikBooking') && method_exists('VikBooking', 'getOperatorInstance')) {
                $operator_instance = VikBooking::getOperatorInstance();
                if (is_object($operator_instance) && method_exists($operator_instance, 'getElements')) {
                    $operators = $operator_instance->getElements();
                }
            }

            $extra_params = [
                'autoschedule' => [
                    'type' => 'checkbox',
                    'default' => 1,
                    'label' => 'Automatische Planung',
                    'help' => 'Wenn aktiviert, werden für jede Änderung oder Stornierung automatisch Frühstücke umgeplant oder storniert.',
                ],
            ];

            if ($operators) {
                $extra_params['operators'] = [
                    'type' => 'elements',
                    'label' => 'Operatoren',
                    'help' => 'Operatoren, denen neue Frühstücksaufgaben automatisch zugewiesen werden.',
                    'elements' => $operators,
                    'multiple' => true,
                    'inline' => false,
                    'asset_options' => [
                        'placeholder' => 'Auswählen',
                        'allowClear' => true,
                    ],
                ];
            }

            return array_merge(
                $this->useVisibilityParams(),
                $extra_params,
                $this->useDefaultParams()
            );
        }
    }
}
