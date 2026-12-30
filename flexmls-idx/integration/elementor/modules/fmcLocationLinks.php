<?php
    class EL_fmcLocationLinks extends EL_FMC_shortcode{ 
        
        protected function integrationWithElementor(){
            $this->settings_fmc = ['title', 'link', 'property_type', 'locations', 'default_view', 'destination'];
        }
        
        protected function render_hook($settings){
            $return = $settings + ['integration' => 'elementor'];
            return $return;
        }
  
        protected function setControlls() {
            $vars = $this->integration_control_vars();
            $property_type = $vars['property_type'] ?? null;
            $api_links = $vars['api_links'] ?? null;
            $location_slug = $vars['location_slug'] ?? null;
            $default_view = $vars['default_view'] ?? null;
            $destination = $vars['destination'] ?? null;

            if ( ! is_array( $property_type ) ) {
                $property_type = array();
            }
            $property_type = array_merge([''=>'All'], $property_type);

            $this->add_control(
                'title',
                    [
                        'label' => __( 'Title', 'plugin-name' ),
                        'type' => \Elementor\Controls_Manager::TEXT,
                        'input_type' => 'text',
                    ]
            );

            $this->add_control(
                'link',
                [
                    'label' => __( 'IDX Link', 'plugin-name' ),
                    'type' => \Elementor\Controls_Manager::SELECT,
                    'options' => $this->modify_array($api_links, 'LinkId', 'Name'),
                    'description' => 'Saved Search IDX link these locations are built upon',
                    'default' => 'default'
                ]
            );

            $this->add_control(
                'property_type',
                [
                    'label' => __( 'Property Type', 'plugin-name' ),
                    'type' => \Elementor\Controls_Manager::SELECT,
                    'options' => $property_type,
                    'description' => 'Link used when search is executed',
                    'default' => ''
                ]
            );

            $this->add_control(
                'locations',
                [
                    'label' => __( 'Location', 'plugin-name' ),
                    'type' => 'location_control',
                    'multiple' => true,
                    'field_slug' => $location_slug,
                ]
            );

            $this->add_control(
                'default_view',
                [
                    'label' => __( 'Default view', 'plugin-name' ),
                    'type' => \Elementor\Controls_Manager::SELECT,
                    'options' => $default_view,
                    'default' => 'list'
                ]
            );

            $this->add_control(
                'destination',
                [
                    'label' => __( 'Send users to', 'plugin-name' ),
                    'type' => \Elementor\Controls_Manager::SELECT,
                    'options' => $destination,
                    'default' => 'local'
                ]
            );
        }  
    
  };