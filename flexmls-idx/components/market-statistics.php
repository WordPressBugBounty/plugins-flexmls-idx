<?php

    class fmcMarketStats extends fmcWidget {


        private $stat_types = array(
            "absorption" => array(
                array("label" => "Absorption Rate (in Months)", "value" => "AbsorptionRate", "selected" => true)
            ),
            "inventory" => array(
                array("label" => "Number of Active Listings", "value" => "ActiveListings", "selected" => true),
                array("label" => "Number of New Listings", "value" => "NewListings", "selected" => true),
                array("label" => "Number of Pended Listings", "value" => "PendedListings"),
                array("label" => "Number of Sold Listings", "value" => "SoldListings")
            ),
            "price" => array(
                array("label" => "Active Avg List Price (in Dollars)", "value" => "ActiveAverageListPrice", "selected" => true),
                array("label" => "New Avg List Price (in Dollars)", "value" => "NewAverageListPrice", "selected" => true),
                array("label" => "Pended Avg List Price (in Dollars)", "value" => "PendedAverageListPrice"),
                array("label" => "Sold Avg List Price (in Dollars)", "value" => "SoldAverageListPrice"),
                array("label" => "Sold Avg Sale Price (in Dollars)", "value" => "SoldAverageSoldPrice"),
                array("label" => "Active Median List Price (in Dollars)", "value" => "ActiveMedianListPrice", "selected" => true),
                array("label" => "New Median List Price (in Dollars)", "value" => "NewMedianListPrice", "selected" => true),
                array("label" => "Pended Median List Price (in Dollars)", "value" => "PendedMedianListPrice"),
                array("label" => "Sold Median List Price (in Dollars)", "value" => "SoldMedianListPrice"),
                array("label" => "Sold Median Sale Price (in Dollars)", "value" => "SoldMedianSoldPrice")
            ),
            "ratio" => array(
                array("label" => "Sale to Original List Price (Percentage)", "value" => "SaleToOriginalListPriceRatio", "selected" => true),
                array("label" => "Sale to List Price (Percentage)", "value" => "SaleToListPriceRatio")
            ),
            "dom" => array(
                array("label" => "Average CDOM (in Days)", "value" => "AverageCdom", "selected" => true),
                array("label" => "Average ADOM (in Days)", "value" => "AverageDom")
            ),
            "volume" => array(
                array("label" => "Active List Volume (in Dollars)", "value" => "ActiveListVolume", "selected" => true),
                array("label" => "New List Volume (in Dollars)", "value" => "NewListVolume", "selected" => true),
                array("label" => "Pended List Volume (in Dollars)", "value" => "PendedListVolume"),
                array("label" => "Sold List Volume (in Dollars)", "value" => "SoldListVolume"),
                array("label" => "Sold Sale Volume (in Dollars)", "value" => "SoldSaleVolume")
            )
        );


        function __construct() {
            global $fmc_widgets;

            $widget_info = $fmc_widgets[ get_class($this) ];

            $widget_ops = array( 'description' => $widget_info['description'] );
            WP_Widget::__construct( get_class($this) , $widget_info['title'], $widget_ops);

            // have WP replace instances of [first_argument] with the return from the second_argument function
            flexmls_add_shortcode($widget_info['shortcode'], array(&$this, 'shortcode'));
            // register where the AJAX calls should be routed when they come in
            add_action('wp_ajax_'.get_class($this).'_shortcode', array(&$this, 'shortcode_form') );
            add_action('wp_ajax_'.get_class($this).'_shortcode_gen', array(&$this, 'shortcode_generate') );

        }


        public static function market_stat_version() {

            $options = get_option('fmc_settings');

            $market_stat_version = isset( $options['market_stat_version'] ) ? $options['market_stat_version'] : 'v1';

            return $market_stat_version ;

        }


        function jelly($args, $settings, $type) {

            global $fmc_api;

            $before_widget = $args['before_widget'] ?? '';
            $before_title = $args['before_title'] ?? '';
            $after_title = $args['after_title'] ?? '';
            $after_widget = $args['after_widget'] ?? '';

            $all_stat_types = $this->stat_types;

            // add to the list only for display purposes
            $all_stat_types['absorption'][] = array('label' => 'Absorption Rate (in Months)', 'value' => 'AbsorptionRate');

            if ($type == "widget" && empty($settings['title']) && flexmlsConnect::use_default_titles()) {
                $settings['title'] = "Market Statistics";
            }

            $title = ( ! empty( $settings['title'] ) ) ? trim( $settings['title'] ) : '';
            $width = ( ! empty( $settings['width'] ) ) ? trim( $settings['width'] ) : '';
            $height = ( ! empty( $settings['height'] ) ) ? trim( $settings['height'] ) : '';
            $chart_type = ( ! empty( $settings['chart_type'] ) ) ? trim( $settings['chart_type'] ) : 'LineChart';
            $stat_type = ( ! empty( $settings['type'] ) ) ? trim( $settings['type'] ) : '';
            $property_type = ( ! empty( $settings['property_type'] ) ) ? trim( $settings['property_type'] ) : '';
            $display = ( ! empty( $settings['display'] ) ) ? trim( $settings['display'] ) : '';
            $location = ( ! empty( $settings['location'] ) ) ? html_entity_decode( trim( $settings['location'] ) ) : '';

            $displays_selected = explode(",", $display);

            if ( empty($stat_type) || ( $stat_type != "absorption" && empty($display)) ) {
                return flexmlsConnect::widget_missing_requirements("Market Statistics", "Type and Display");
            }

            $locations = flexmlsConnect::parse_location_search_string($location);

            $loc_name = "";
            $loc_value_nice = "";

            foreach ($locations as $loc) {
                $loc_name = $loc['f'];
                $loc_value_nice = $loc['v'];
            }

            $return = '';

            $api_market_stats = $fmc_api->GetMarketStats($stat_type, $display, $property_type, $loc_name, $loc_value_nice);
            

            if ($api_market_stats === false) {
                return flexmlsConnect::widget_not_available($fmc_api, false, $args, $settings);
            }


            if (isset($auto_rotate) && $auto_rotate != 0 && $auto_rotate < 1000) {
                $auto_rotate = $auto_rotate * 1000;
            }

            if ($type == "widget") {
                $default_width = 200;
                $default_height = 200;
            }
            else {
                $default_width = 480;
                $default_height = 200;
            }

            if (empty($width)) {
                $width = $default_width;
            }
            if (empty($height)) {
                $height = $default_height;
            }

            $return .= $before_widget;

            if ( !empty($title) ) {
                $return .= $before_title;
                $return .= wp_kses_post( $title );
                $return .= $after_title;
            }

            $return .= '<div class="flexmls_connect__market_stats">';

            //v1
            if ( self::market_stat_version() == 'v1' ) {

                // Printed with a "px" suffix, so only numbers were ever valid CSS here.
                $v1_width = is_numeric( $width ) ? $width : '';
                $v1_height = is_numeric( $height ) ? $height : '';

                $return .= '
        <div class="flexmls_connect__market_stats_graph" style="max-width: ' . $v1_width . 'px; height:' . $v1_height . 'px;"></div>
        <div class="flexmls_connect__market_stats_legend" style="max-width: ' . $v1_width . 'px;"></div>
        <ul>';
            }

            foreach ($all_stat_types[$stat_type] as $all_stat_types_index => $opt) {
                $label = $opt['label'];
                $code = $opt['value'];


                if(isset($api_market_stats[$code])){
                    if ( is_array($api_market_stats[$code]) ) {
                        $stats = $api_market_stats[$code];

                        krsort($stats);
                        $stat_val = array();

                        foreach ($stats as $st) {
                            if (empty($st)) {
                                $st = 0;
                            }
                            $stat_val[] = $st;
                        }

                    if( self::market_stat_version() == 'v1' ) {

                        $return .= "<li style='display: none' data-connect-label='{$label}'>" . implode(",", $stat_val) . "</li>";
                    }
                }

            }

                if( self::market_stat_version() == 'v1' ) {
                    $return .= '</ul>';
                }

            $return .= $after_widget;

            }

            $return .= '</div>';

            if (self::market_stat_version() === 'v2') {

                $sanitized_all_stat_types_index = esc_js($all_stat_types_index);
                $sanitized_width = (int)$width;
                $sanitized_height = (int)$height;
                // Printed as a bare JS identifier (Chartkick.<name>), where esc_js() doesn't stop injected code.
                $sanitized_chart_type = preg_match( '/^[A-Za-z]+$/', $chart_type ) ? $chart_type : 'LineChart';

                // Prepare data for JavaScript
                $chart_data = [];

                // Determine which data to process based on 'AbsorptionRate'
                $data_source_keys = [];
                if (isset($api_market_stats['AbsorptionRate'])) {
                    $data_source_keys[] = 'AbsorptionRate';
                } else {
                    $data_source_keys = $displays_selected;
                }

                foreach ($data_source_keys as $display_value) {
                    $display_name = esc_js($display_value); // Sanitize display name for JS
                    $data_points = [];

                    if (isset($api_market_stats['Dates']) && is_array($api_market_stats['Dates'])) {
                        foreach ($api_market_stats['Dates'] as $index => $market_stat_date) {
                            // Ensure data exists before trying to access it
                            if (isset($api_market_stats[$display_value][$index])) {
                                $sanitized_date = esc_js($market_stat_date);
                                $sanitized_value = is_numeric($api_market_stats[$display_value][$index]) ? (float)$api_market_stats[$display_value][$index] : 0;
                                $data_points[$sanitized_date] = $sanitized_value;
                            }
                        }
                    }
                    $chart_data[] = [
                        'name' => $display_name,
                        'data' => $data_points,
                    ];
                }

                // Encode data to JSON for safe JavaScript consumption (HEX flags avoid </script> breakout)
                $json_chart_data = wp_json_encode( $chart_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );

                $market_random_number = wp_rand( 1, 1000 );


                $return = '';

                $title_sanitized = esc_html( $title );

                $return .= '<h3>' . $title_sanitized . '</h3>';

                // Using heredoc for cleaner HTML/JavaScript output
                $return .= <<<HTML
    <script>
        const data_{$market_random_number} = {$json_chart_data};
    </script>
    <div id="chart{$market_random_number}" style="width: {$sanitized_width}px; height: {$sanitized_height}px;"></div>
    <script>
        new Chartkick.{$sanitized_chart_type}("chart{$market_random_number}", data_{$market_random_number}, {stacked: true});
    </script>
    HTML;
            }

// Always include the disclaimer, regardless of the version check
            $return .= '<p class="flexmls_connect__disclaimer">Information is deemed to be reliable, but is not guaranteed. &copy; ' . date("Y") . '</p>';

            return $return;

        }


        function widget($args, $instance) {
            echo $this->jelly($args, $instance, "widget");
        }


        function shortcode($attr = array()) {

            $args = array(
                'before_title' => '<h3>',
                'after_title' => '</h3>',
                'before_widget' => '',
                'after_widget' => ''
            );

            return $this->jelly($args, $attr, "shortcode");

        }


        function settings_form($instance) {

            $title =          array_key_exists('title', $instance) ? esc_attr($instance['title']) : "";
            $width =          array_key_exists('width', $instance) ? esc_attr($instance['width']) : "";
            $height =         array_key_exists('height', $instance) ? esc_attr($instance['height']) : "";
            $chart_type =     array_key_exists('chart_type', $instance) ? esc_attr($instance['chart_type']) : "line";
            $type =           array_key_exists('type', $instance) ? esc_attr($instance['type']) : "";
            $property_type =  array_key_exists('property_type', $instance) ? esc_attr($instance['property_type']) : "";
            $display =        array_key_exists('display', $instance) ? esc_attr($instance['display']) : "";
            $location =       array_key_exists('location', $instance) ? $instance['location'] : "";


            $display_selected = explode(",", $display);

            $selected_code = " selected='selected'";

            $chart_type_list = $this->get_chart_types();

            $type_options = $this->get_type_options();

            $api_property_type_options = $this->get_property_type_options();

            $display_options = array();

            if (is_array($this->stat_types) && array_key_exists($type, $this->stat_types)) {
                $these_display_options = $this->stat_types[$type];
            }
            else {
                $these_display_options = array();
            }
            foreach ($these_display_options as $opt) {
                $display_options[$opt['value']] = $opt['label'];
            }

            $special_neighborhood_title_ability = $this->get_special_neighborhood_title_ability($instance);

            $return = "";

            $return .= "
    
          <p>
            <label for='".$this->get_field_id('title')."'>" . __('Title:') . "</label>
            <input fmc-field='title' fmc-type='text' type='text' class='widefat' id='".$this->get_field_id('title')."' name='".$this->get_field_name('title')."' value='{$title}' />
            $special_neighborhood_title_ability
          </p>
    
          <p>
            <label for='".$this->get_field_id('width')."'>" . __('Width:') . "</label>
            <input fmc-field='width' fmc-type='text' type='text' id='".$this->get_field_id('width')."' name='".$this->get_field_name('width')."' value='{$width}' />
          </p>
    
          <p>
            <label for='".$this->get_field_id('height')."'>" . __('Height:') . "</label>
            <input fmc-field='height' fmc-type='text' type='text' id='".$this->get_field_id('height')."' name='".$this->get_field_name('height')."' value='{$height}' />
          </p>";

            if( self::market_stat_version() == 'v2' ) {
           $return .= "<p>
            <label for='".$this->get_field_id('chart_type')."'>" . __('Graph Style:') . "</label>
              <select fmc-field='chart_type' fmc-type='select' id='".$this->get_field_id('chart_type')."' name='".$this->get_field_name('chart_type')."' class='flexmls_connect__chart_type'>
                ";
            foreach ($chart_type_list as $l => $lv) {
                $is_selected = ($l == $type) ? $selected_code : "";
                $return .= "<option value='{$l}'{$is_selected}>{$lv}</option>";
            }
            $return .= "
              </select><br />
          </p>";


    }//end of if check
            $return .= "
          <p>
            <label for='".$this->get_field_id('type')."'>" . __('Type:') . "</label>
              <select fmc-field='type' fmc-type='select' id='".$this->get_field_id('type')."' name='".$this->get_field_name('type')."' class='flexmls_connect__stat_type'>
                ";

            foreach ($type_options as $k => $v) {
                $is_selected = ($k == $type) ? $selected_code : "";
                $return .= "<option value='{$k}'{$is_selected}>{$v}</option>";
            }

            $return .= "
              </select><br /><span class='description'>Which type of chart to display</span>
          </p>";

            $return .= "
          <p>
            <label for='".$this->get_field_id('display')."'>" . __('Display:') . "</label>
              <select fmc-field='display' fmc-type='select' id='".$this->get_field_id('display')."' name='".$this->get_field_name('display')."[]' class='flexmls_connect__stat_display' style='height: 110px;' size='5' multiple='multiple'>
                ";

            foreach ($display_options as $k => $v) {
                $is_selected = (in_array($k, $display_selected)) ? $selected_code : "";
                $return .= "<option value='{$k}'{$is_selected}>{$v}</option>";
            }

            $return .= "
              </select><br /><span class='description'>What statistics to display</span>
          </p>
    
          <p>
            <label for='".$this->get_field_id('property_type')."'>" . __('Property Type:') . "</label>
            <select fmc-field='property_type' fmc-type='select' id='".$this->get_field_id('property_type')."' name='".$this->get_field_name('property_type')."' class='flexmls_connect__property_type'>
                ";

            $return .= "<option value=''>All</option>";
            foreach ($api_property_type_options as $k => $v) {
                $is_selected = ($k == $property_type) ? $selected_code : "";
                $return .= "<option value='{$k}'{$is_selected}>{$v}</option>";
            }

            $return .= "
            </select>
          </p>
    
          <p>
            <label for='".$this->get_field_id('location')."'>" . __('Location:') . "</label> 
    
            <select class='flexmlsAdminLocationSearch' type='hidden' style='width: 100%;' 
              id='" . $this->get_field_id('location') . "' name='" . $this->get_field_name('location_input') . "'
              data-portal-slug='" . \flexmlsConnect::get_portal_slug() . "'>
            </select>
          
            <input fmc-field='location' fmc-type='text' type='hidden' value=\"{$location}\" 
              name='" . $this->get_field_name('location') . "' class='flexmls_connect__location_fields' />
          </p>
          
              ";

            $return .= "<input type='hidden' name='shortcode_fields_to_catch' value='title,width,height,chart_type,type,display,property_type,location' />";
            $return .= "<input type='hidden' name='widget' value='". get_class($this) ."' />";

            return $return;
        }

        function integration_view_vars(){
            $vars = array();

            $vars['title'] = '';
            $vars['title_description'] = flexmlsConnect::special_location_tag_text();
            $vars['width'] = 480;
            $vars['height'] = 200;
            $vars['chart_type'] = $this->get_chart_types();
            $vars['type_options'] = $this->get_type_options();
            $vars['stat_types'] = $this->stat_types;
            $vars['property_type_options'] = $this->get_property_type_options();
            $vars['location_slug'] = flexmlsConnect::get_portal_slug();

            return $vars;
        }

        private function get_special_neighborhood_title_ability($instance){
            $special_neighborhood_title_ability = null;
            if (array_key_exists('_instance_type', $instance) && $instance['_instance_type'] == "shortcode") {
                $special_neighborhood_title_ability = flexmlsConnect::special_location_tag_text();
            }
            return $special_neighborhood_title_ability;
        }

        private function get_chart_types(){

            $chart_types = array(
                'LineChart' => 'Line',
                'ColumnChart' => 'Column',
                'BarChart' => 'Bar',
                'AreaChart' => 'Area',
                'ScatterChart' => 'Scatter',
            );

            return $chart_types;

        }

        private function get_type_options(){
            $type_options = array(
                "absorption" => "Absorption Rate",
                "inventory" => "Inventory",
                "price" => "Prices",
                "ratio" => "Sale to Original List Price Ratio",
                "dom" => "Sold DOM",
                "volume" => "Volume"
            );
            return $type_options;
        }

        private function get_property_type_options(){
            global $fmc_api;
            $types = $fmc_api->GetPropertyTypes();
            return is_array( $types ) ? $types : array();
        }

        function update($new_instance, $old_instance) {
            $instance = $old_instance;

            $instance['title'] = isset($new_instance['title']) ? strip_tags($new_instance['title']) : ($instance['title'] ?? '');
            $instance['width'] = isset($new_instance['width']) ? strip_tags($new_instance['width']) : ($instance['width'] ?? '');
            $instance['height'] = isset($new_instance['height']) ? strip_tags($new_instance['height']) : ($instance['height'] ?? '');
            $instance['chart_type'] = isset($new_instance['chart_type']) ? strip_tags($new_instance['chart_type']) : ($instance['chart_type'] ?? '');
            $instance['type'] = isset($new_instance['type']) ? strip_tags($new_instance['type']) : ($instance['type'] ?? '');
            $instance['property_type'] = isset($new_instance['property_type']) ? strip_tags($new_instance['property_type']) : ($instance['property_type'] ?? '');
            $instance['display'] = (isset($new_instance['display']) && is_array($new_instance['display']))
                ? implode(",", array_map('strip_tags', $new_instance['display']))
                : ($instance['display'] ?? '');
            $instance['location'] = isset($new_instance['location']) ? strip_tags($new_instance['location']) : ($instance['location'] ?? '');

            return $instance;
        }


    }