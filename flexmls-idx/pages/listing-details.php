<?php

#[\AllowDynamicProperties]
class flexmlsConnectPageListingDetails extends flexmlsConnectPageCore {

  private $listing_data;
  protected $search_criteria;
  protected $type;
  protected $property_detail_values;
  private $custom_field_label_map = null;
  private $field_order_custom_field_keys = array();

  function __construct( $api, $type = null ){

    parent::__construct($api);
    $this->type = is_null($type) ? 'fmc_tag' : $type;

    add_filter( 'wpseo_title', array( $this, 'wpseo_title' ), 0 );
    add_filter( 'wpseo_canonical', array( $this, 'wpseo_canonical' ), 0 );
    add_filter( 'wp_robots', array($this, 'wp_robots_noindex_listing'), 0 );
    
    // Handle other SEO plugins
    add_filter( 'rank_math/frontend/canonical', array( $this, 'rankmath_canonical' ), 0 );
    add_filter( 'aioseo_canonical_url', array( $this, 'aioseo_canonical' ), 0 );
    add_filter( 'the_seo_framework_meta_canonical', array( $this, 'seo_framework_canonical' ), 0 );
    add_filter( 'seopress_canonical', array( $this, 'seopress_canonical' ), 0 );
    add_filter( 'seopress_titles_canonical', '__return_empty_string', 99 );
    add_filter( 'the_seo_framework_meta_render_data', array( $this, 'remove_seo_framework_canonical' ), 10 );

    // Titles and meta descriptions: SEO plugins replace the core document title and print
    // their own description, so hand them the listing values instead of printing a second tag.
    add_filter( 'rank_math/frontend/title', array( $this, 'seo_plugin_full_title' ), 99 );
    add_filter( 'aioseo_title', array( $this, 'seo_plugin_full_title' ), 99 );
    add_filter( 'seopress_titles_title', array( $this, 'seo_plugin_full_title' ), 99 );
    add_filter( 'the_seo_framework_title_from_generation', array( $this, 'seo_plugin_title_without_site_name' ), 99 );
    add_filter( 'the_seo_framework_title_from_custom_field', array( $this, 'seo_plugin_title_without_site_name' ), 99 );

    add_filter( 'wpseo_metadesc', array( $this, 'seo_plugin_description' ), 99 );
    add_filter( 'rank_math/frontend/description', array( $this, 'seo_plugin_description' ), 99 );
    add_filter( 'aioseo_description', array( $this, 'seo_plugin_description' ), 99 );
    add_filter( 'seopress_titles_desc', array( $this, 'seo_plugin_description' ), 99 );
    add_filter( 'the_seo_framework_generated_description', array( $this, 'seo_plugin_description' ), 99 );
    add_filter( 'the_seo_framework_custom_field_description', array( $this, 'seo_plugin_description' ), 99 );

    add_action('wp_head', array($this, 'wp_meta_description_tag'), 0 );
    add_action('wp_head', array($this, 'open_graph_tags'), 0 );
    
    // Prevent SEO plugins from outputting OpenGraph tags on listing detail pages
    add_filter( 'wpseo_frontend_presenters', array( $this, 'filter_presenters' ), 10 );
    
    // Rank Math - Disable OpenGraph tags
    add_action( 'rank_math/head', array( $this, 'disable_rankmath_opengraph' ), 0 );
    
    // All in One SEO - Disable OpenGraph tags
    add_filter( 'aioseo_facebook_tags', array( $this, 'disable_aioseo_facebook_tags' ), 10 );
    add_filter( 'aioseo_twitter_tags', array( $this, 'disable_aioseo_twitter_tags' ), 10 );
    
    // SEOPress - Disable OpenGraph and Twitter tags
    $this->setup_seopress_disabling();
    
    // The SEO Framework - Disable OpenGraph tags
    add_filter( 'the_seo_framework_og_output', array( $this, 'disable_seo_framework_opengraph' ), 10 );
    // The SEO Framework 5.x no longer uses the_seo_framework_og_output; drop its social tag pools instead.
    add_filter( 'the_seo_framework_meta_generator_pools', array( $this, 'remove_seo_framework_social_pools' ), 10 );
    
    // Jetpack - Disable OpenGraph tags
    add_filter( 'jetpack_enable_open_graph', array( $this, 'disable_jetpack_opengraph' ), 10 );

    add_action( 'wp_head', array( $this, 'structured_data_tag' ), 1 );
  }

  function structured_data_tag() {
    flexmlsListingStructuredData::output( $this->listing_data );
  }

  function wp_head(){

    if ( $this->uses_v2_template() ) {
      $this->render_template_styles();
    }
  }

  function pre_tasks($tag) {
    global $fmc_special_page_caught;
    global $fmc_api;

    add_action( 'wp_head', array( $this, 'wp_head' ) );


    
    list($params, $cleaned_raw_criteria, $context) = $this->parse_search_parameters_into_api_request();

    $this->search_criteria = $cleaned_raw_criteria;

    preg_match('/mls\_(.*?)$/', $tag, $matches);

    $id_found = (isset($matches[1])) ? $matches[1] : '';

    $filterstr = "ListingId Eq '{$id_found}'";

    if ( $mls_id = flexmlsConnect::wp_input_get('m') ) {
      $filterstr .= " and MlsId Eq '".$mls_id."'";
    }

    $params = array(
        '_filter' => $filterstr,
        '_limit' => 1,
        '_expand' => 'Photos,Videos,OpenHouses,VirtualTours,Documents,Rooms,CustomFields,Supplement'
    );
    $result = $this->api->GetListings($params);

    $listing = (is_countable($result) && count($result) > 0) ? $result[0] : null;

    $fmc_special_page_caught['type'] = "listing-details";

    $this->listing_data = $listing;

    if ($listing != null) {
      $this->maybe_redirect_to_canonical_listing_url( $listing );
      $fmc_special_page_caught['page-title'] = flexmlsConnect::make_nice_address_title($listing);
      $fmc_special_page_caught['post-title'] = flexmlsConnect::make_nice_address_title($listing);
      $fmc_special_page_caught['page-url'] = flexmlsConnect::make_nice_address_url($listing);
      $this->send_last_modified_header( $listing );
    }
    else {
      $page = flexmlsConnect::get_no_listings_page_number();
      $page_data = get_post($page);
      $fmc_special_page_caught['page-title'] = "Listing Not Available";
      $fmc_special_page_caught['post-title'] = $page_data->post_title;

      $this->send_unavailable_listing_status( $result );
    }

  }

  /**
   * 301 to the canonical address URL when the requested IDX slug doesn't match it
   * (any "*-mls_{id}" slug otherwise serves the listing) or the request path is
   * missing the canonical's trailing slash.
   *
   * Only runs for real IDX listing URLs (fmc_tag / fmc_vow_tag). Shortcode and
   * widget embeds call pre_tasks() with a synthetic "-mls_{id}" tag on normal
   * WordPress pages; redirecting there blanks or leaves the custom page URL.
   */
  private function maybe_redirect_to_canonical_listing_url( $listing ) {
    if ( ! flexmlsConnect::generate_nice_urls() || is_admin() || wp_doing_ajax() ) {
      return;
    }
    if ( headers_sent() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
      return;
    }
    // As in redirect_canonical(): a 301 would turn a POST into a GET and drop its body.
    $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
    if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
      return;
    }
    // Shortcode/widget embeds are not IDX permalink requests.
    $idx_tag = get_query_var( 'fmc_tag' );
    if ( ! $idx_tag ) {
      $idx_tag = get_query_var( 'fmc_vow_tag' );
    }
    if ( ! $idx_tag ) {
      return;
    }
    if ( ! apply_filters( 'flexmls_redirect_listing_to_canonical_url', true, $listing ) ) {
      return;
    }
    $canonical_url = flexmlsConnect::make_nice_address_url( $listing, array(), $this->type );
    if ( '' === $canonical_url ) {
      return;
    }
    $canonical_slug = basename( untrailingslashit( (string) wp_parse_url( $canonical_url, PHP_URL_PATH ) ) );
    $request_slug   = untrailingslashit( (string) $idx_tag );
    // The fmc_tag query var never includes the trailing slash, so check the request path.
    $request_uri    = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
    $request_path   = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
    $has_slash      = ( '' === $request_path || '/' === substr( $request_path, -1 ) );
    if ( '' === $canonical_slug || ( $canonical_slug === $request_slug && $has_slash ) ) {
      return;
    }
    $query = (string) wp_parse_url( $request_uri, PHP_URL_QUERY );
    $redirect_url = ( '' !== $query ) ? $canonical_url . '?' . $query : $canonical_url;
    wp_safe_redirect( $redirect_url, 301, 'Flexmls IDX' );
    exit;
  }

  private function send_last_modified_header( $listing ) {
    if ( headers_sent() || empty( $listing['StandardFields']['ModificationTimestamp'] ) ) {
      return;
    }
    $modified = strtotime( $listing['StandardFields']['ModificationTimestamp'] );
    if ( false === $modified ) {
      return;
    }
    header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $modified ) . ' GMT' );
  }

  /**
   * 410 when the API confirms the listing doesn't exist; 503 when the API call itself failed,
   * so an outage isn't read by search engines as the listing being removed.
   */
  private function send_unavailable_listing_status( $api_result ) {
    if ( headers_sent() || 'fmc_vow_tag' === $this->type ) {
      return;
    }
    if ( false === $api_result || ! is_array( $api_result ) ) {
      status_header( 503 );
      header( 'Retry-After: 3600' );
    } else {
      status_header( (int) apply_filters( 'flexmls_unavailable_listing_status', 410 ) );
    }
    nocache_headers();
  }


  function generate_page($from_shortcode = false) {
    global $fmc_api;
    global $fmc_special_page_caught;
    global $fmc_plugin_url;
    global $fmc_api_portal;

    if ($this->type == 'fmc_vow_tag' && !$fmc_api_portal->is_logged_in()){
      return "Sorry, but you must <a href={$fmc_api_portal->get_portal_page()}>log in</a> to see this page.<br />";
    }

    if ($this->listing_data == null) {
      if (flexmlsConnect::get_no_listings_pref() == 'page'){
        $page = flexmlsConnect::get_no_listings_page_number();
        $page_data = get_post($page);
        remove_filter('the_content', array('flexmlsConnectPage', 'custom_post_content'));
        return apply_filters('the_content', $page_data->post_content);
      } else {
        return "This listing is no longer available.";
      }
    }

    $standard_fields_plus = $this->api->GetStandardFields();
    $standard_fields_plus = (is_array($standard_fields_plus) && isset($standard_fields_plus[0])) ? $standard_fields_plus[0] : array();

    $options = get_option('fmc_settings');

    // set some variables
    $record =& $this->listing_data;
    if ( ! isset( $record['StandardFields'] ) || ! is_array( $record['StandardFields'] ) ) {
      return '<p>This listing is missing required data.</p>';
    }
    $sf =& $record['StandardFields'];
    $listing_address = flexmlsConnect::format_listing_street_address($record);
    $first_line_address = (isset($listing_address[0])) ? htmlspecialchars($listing_address[0]) : '';
    $second_line_address = (isset($listing_address[1])) ? htmlspecialchars($listing_address[1]) : '';
    $one_line_address = (isset($listing_address[2])) ? htmlspecialchars($listing_address[2]) : '';
    $one_line_address_add_slashes = (isset($listing_address[2])) ? addslashes($listing_address[2]) : '';
    $one_line_without_zip_address = flexmlsSearchUtil::one_line_without_zip_address( $record );
    $mls_fields_to_suppress = flexmlsSearchUtil::mls_fields_to_suppress( $sf );

    $compList = flexmlsConnect::mls_required_fields_and_values("Detail",$record);

    $custom_fields = array();
    if (isset($record["CustomFields"]) && is_array($record["CustomFields"]) && isset($record["CustomFields"][0]) && is_array($record["CustomFields"][0]["Main"])) {
      foreach ($record["CustomFields"][0]["Main"] as $data) {
        foreach ($data as $group_name => $fields) {
          foreach ($fields as $field) {
            foreach ($field as $field_name => $val) {
              // check if the field already exists
              if( array_key_exists("Main", $custom_fields) and
                  array_key_exists($group_name, $custom_fields["Main"]) and
                  array_key_exists($field_name, $custom_fields["Main"][$group_name]) ) {
                // if it is an array, add the value to the end
                if(is_array($custom_fields["Main"][$group_name][$field_name])) {
                  $custom_fields["Main"][$group_name][$field_name][] = $val;
                }
                // if it's not, move the value to an array, and add the new value
                else {
                  $current_val = $custom_fields["Main"][$group_name][$field_name];
                  $custom_fields["Main"][$group_name][$field_name] = array($current_val, $val);
                }
              }
              // if the field doesn't already exsist, jsut add it normally
              else {
                $custom_fields["Main"][$group_name][$field_name]= $val;
              }
            }
          }
        }
      }
    }

    if (isset($record["CustomFields"]) && is_array($record["CustomFields"]) && isset($record["CustomFields"][0]) && isset($record["CustomFields"][0]["Details"]) && is_array($record["CustomFields"][0]["Details"])) {
      foreach ($record["CustomFields"][0]["Details"] as $data) {
        foreach ($data as $group_name => $fields)
          foreach ($fields as $field)
            foreach ($field as $field_name => $val)
              $custom_fields["Details"][$group_name][$field_name]= $val;
      }
    }


    $this->build_custom_field_label_map();
    $this->field_order_custom_field_keys = array();

    $MlsFieldOrder = $this->api->GetFieldOrder($sf["PropertyType"]);
    $property_features_values = array();
    if( is_array($MlsFieldOrder) && !empty($MlsFieldOrder) ){
      foreach ($MlsFieldOrder as $field){
        foreach ($field as $name => $key){
          foreach ($key as $property){

            if ( isset( $property['Domain'] ) && $property['Domain'] !== 'StandardFields' ) {
              $this->track_field_order_custom_field_key( $property );
            }

            if (in_array($property["Label"],$mls_fields_to_suppress)){
              continue;
            }

            $is_standard_Field = false;
            if (isset($property["Domain"]) and (isset($sf[$property["Field"]]))){
              /* Temporary hack to prevent warnings until Field Ordering gets rewritten */
              if (is_array($sf[$property["Field"]])){
                continue;
              }
              if ($property["Domain"] == "StandardFields" and
                  flexmlsConnect::is_not_blank_or_restricted($sf[$property["Field"]])){
                $is_standard_Field = true;
              }
            }

            $main_custom_val = $this->get_custom_field_section_value( $custom_fields, 'Main', $name, $property );
            $detail_custom_val = $this->get_custom_field_section_value( $custom_fields, 'Details', $name, $property );

            $detail_custom_bool = ( $detail_custom_val === true );
            $custom_custom_bool = ( $main_custom_val === true );

            // Check if for Custom field Details
            $custom_details = false;
            if (isset($property["Detail"]) && $detail_custom_val !== null ){
              $custom_details = $property["Detail"] and flexmlsConnect::is_not_blank_or_restricted($detail_custom_val);
            }

            $custom_main = false;
            if ( $main_custom_val !== null ) {
              $custom_main = flexmlsConnect::is_not_blank_or_restricted( $main_custom_val );
            }

            //Standard Fields
            if( $is_standard_Field ){
              if( 'PublicRemarks' == $property[ 'Field' ] ){
                continue; //WP-325
              }
              switch( $property[ 'Label' ] ){
                case 'List Price':
                case 'Current Price':
                case 'Sold Price':
                if ( flexmlsConnect::is_not_blank_or_restricted( $sf['ClosePrice'] ?? '' ) && ( $sf['MlsStatus'] ?? '' ) == 'Closed') : 
                  if( $property[ 'Label' ] == 'List Price'){
                    $property[ 'Label' ] = 'Sold Price';
                  }
                  $this->add_property_detail_value( '$' . flexmlsConnect::gentle_price_rounding( $sf['ClosePrice'] ), $property[ 'Label' ], $name );
                else:
                  $this->add_property_detail_value( '$' . flexmlsConnect::gentle_price_rounding( $sf[ $property[ 'Field' ] ] ), $property[ 'Label' ], $name );
                endif;
                break;
                default:
                $this->add_property_detail_value( $sf[ $property[ 'Field' ] ], $property[ 'Label' ], $name );
              }
            }

            //Custom Fields with value of true are placed in property feature section
            else if ($detail_custom_bool or $custom_custom_bool){
              $custom_display_label = $this->resolve_field_order_custom_field_label( $property );
              if ( $custom_display_label !== null ) {
                $property_features_values[$name][] = $custom_display_label;
              }
            }
            //Custom Fields - DETAIL
            else if ($custom_details){
              $custom_display_label = $this->resolve_field_order_custom_field_label( $property );
              if ( $custom_display_label !== null ) {
                $this->property_detail_values[$name][] = "<b>".$custom_display_label.":</b> " . $detail_custom_val;
              }
            }

            //Custom Fields - MAIN
            else if ($custom_main){
              $custom_display_label = $this->resolve_field_order_custom_field_label( $property );
              if ( $custom_display_label !== null ) {
                $this->add_property_detail_value( $main_custom_val, $custom_display_label, $name );
              }
            }
          }
        }
      }
     }
     $room_fields = $this->api->GetRoomFields($sf['MlsId']);
     $room_names = array();
     $room_values = array();
     // Column order must follow $room_fields keys; values are matched by field key ($rfk), not Label —
     // some MLSes define multiple room fields with the same Label (e.g. two "Length" columns). Matching
     // by label pushed the same value into every column with that label, duplicating data.
     $room_field_keys_ordered = array();

     if ( is_array( $room_fields ) ) {
       foreach ( $room_fields as $field_key => $mls_named_room ) {
         if ( ! is_array( $mls_named_room ) || ! isset( $mls_named_room['Label'] ) ) {
           continue;
         }
         array_push( $room_names, $mls_named_room['Label'] );
         array_push( $room_field_keys_ordered, $field_key );
         array_push( $room_values, array() );
       }
     }
     $room_information_values = array();

     if ( count( $sf['Rooms'] ?? array() ) > 0 ) {

       foreach ( ( $sf['Rooms'] ?? array() ) as $r ) {

         foreach ($r['Fields'] as $rf) {
           foreach ($rf as $rfk => $rfv) {

             if ( is_array( $room_fields ) && array_key_exists( $rfk, $room_fields ) ) {
               $idx = array_search( $rfk, $room_field_keys_ordered, true );
               if ( $idx !== false ) {
                 array_push( $room_values[ $idx ], $rfv );
               }
             } else {
               // Field key not in MLS room metadata: match header text once (avoid duplicate Label columns).
               for ( $i = 0; $i < count( $room_names ); $i++ ) {
                 if ( (string) $rfk === (string) $room_names[ $i ] ) {
                   array_push( $room_values[ $i ], $rfv );
                   break;
                 }
               }
             }
             /*if     ($label == "Room") {
               $this_name = $rfv;
             }*/
           }
         }
       }

       //if all values in a field are zero append them to an array
       $toUnset = array();
       for ($i=0;$i<count($room_values);$i++){
         if (!array_filter($room_values[$i])) {
           array_push($toUnset,$i);
         }
       }
       //unset causes issues if attempt to do this in above for loop
       foreach ($toUnset as $index){
         unset($room_values[$index]);
         unset($room_names[$index]);
       }
       //reset the indexes to have order 0,1,2,...
       $room_values=array_values($room_values);
       $room_names= array_values($room_names);
     }


    // find the count for media stuff
    $count_photos = count( $sf['Photos'] ?? array() );
    $count_videos = count( $sf['Videos'] ?? array() );
    $count_tours = count( $sf['VirtualTours'] ?? array() );
    $count_openhouses = count( $sf['OpenHouses'] ?? array() );

    if ( $this->uses_v2_template() ) {
      ob_start();
  			global $fmc_plugin_dir;
  			require( $fmc_plugin_dir . "/views/v2/fmcListingDetails.php" );
  			$content = ob_get_contents();
  		ob_end_clean();
      return $content;
    }

    ob_start();
    flexmlsPortalPopup::popup_portal('detail_page');

    echo "<div class='flexmls_connect__prev_next'>";
    if ( $this->has_previous_listing() )
      echo "<button class='flexmls_connect__button left' href='". $this->browse_previous_url() ."'><img src='{$fmc_plugin_url}/assets/images/left.png' align='absmiddle' alt='Previous Listing' title='Previous Listing' /> Prev</button>";
    if ( $this->has_next_listing() )
      echo "<button class='flexmls_connect__button right' href='". $this->browse_next_url() ."'>Next <img src='{$fmc_plugin_url}/assets/images/right.png' align='absmiddle' alt='Next Listing' title='Next Listing' /></button>";
    echo "</div>";

    // begin
    echo "<div class='flexmls_connect__sr_detail' title='{$one_line_address} - MLS# {$sf['ListingId']}'>";



    echo "<hr class='flexmls_connect__sr_divider'>";
    echo "<div class='flexmls_connect__sr_address'>";

    // show price
    echo "<div class='flexmls_connect__ld_price'>";
    $ld_price = flexmlsConnect::format_listing_standard_price_display( $sf );
    if ( $ld_price !== '' ) {
      echo '<div>' . esc_html( $ld_price ) . '</div>';
    }
    echo "</div>";
    fmcAccount::write_carts($record);

    // show top address details
    if (!empty($first_line_address)) echo "{$first_line_address}<br />";
    if (!empty($second_line_address)) echo "{$second_line_address}<br />";
    echo "MLS# {$sf['ListingId']}<br />";

    $status_class = ( ( $sf['MlsStatus'] ?? '' ) == 'Closed' ) ? 'status_closed' : '';

    if ( ( $sf['MlsStatus'] ?? '' ) != 'Active' and !in_array( "MlsStatus", $mls_fields_to_suppress))
      echo "Status: <span class='flexmls_connect__ld_status {$status_class}'>" . esc_html( $sf['MlsStatus'] ?? '' ) . "</span><br />";

    // show under address details (beds, baths, etc.)
    $under_address_details = array();

    if ( flexmlsConnect::is_not_blank_or_restricted( $sf['BedsTotal'] ?? '' ) )
      $under_address_details[] = $sf['BedsTotal'] .' beds';
    if ( flexmlsConnect::is_not_blank_or_restricted( $sf['BathsTotal'] ?? '' ) )
      $under_address_details[] = $sf['BathsTotal'] .' baths';
    if ( flexmlsConnect::is_not_blank_or_restricted( $sf['BuildingAreaTotal'] ?? '' ) )
      $under_address_details[] = $sf['BuildingAreaTotal'] .' sqft';

    echo implode(" &nbsp;|&nbsp; ", $under_address_details) . "<br />";

    echo "</div>";
    echo "<hr class='flexmls_connect__sr_divider'>";


    // display buttons
    echo "<div class='flexmls_connect__sr_details'>";

    // first, media buttons are on the right
    echo "<div class='flexmls_connect__right'>";
    if ($count_videos > 0) {
      echo "<button class='video_click' rel='v-{$sf['ListingKey']}'>Videos ({$count_videos})</button>";
      if ($count_tours > 0) {
        echo " &nbsp;|&nbsp; ";
      }
    }
    if ($count_tours > 0) {
      echo "<button class='tour_click' rel='t-{$sf['ListingKey']}'>Virtual Tours ({$count_tours})</button>";
    }
    echo "</div>";

    // Share and Print buttons
    echo "<div class='flexmls_connect__ld_button_group'>";
      echo "<button class='print_click' onclick='flexmls_connect.print(this);'><img src='{$fmc_plugin_url}/assets/images/print.png'align='absmiddle' alt='Print' title='Print' /> Print</button>";

      $api_my_account = $this->api->GetMyAccount();
      $api_prefs = $this->api->GetPreferences();
      if (!is_array($api_prefs) || !isset($api_prefs['RequiredFields']) || !is_array($api_prefs['RequiredFields'])) {
        $api_prefs['RequiredFields'] = array();
      }
      $phone_req = in_array('phone', $api_prefs['RequiredFields']);
      $address_req = in_array('address', $api_prefs['RequiredFields']);
      $show_listing_lead_actions = flexmlsConnect::should_show_listing_lead_ctas( $sf, $options );

      if ( $show_listing_lead_actions && isset($api_my_account['Name']) && isset($api_my_account['Emails'][0]['Address'])) : ?>
        <button onclick="flexmls_connect.scheduleShowing({
          'id': '<?php echo addslashes( $sf['ListingKey'] ?? '' ); ?>',
          'listingKey': '<?php echo addslashes( $sf['ListingKey'] ?? '' ); ?>',
          'listingId': '<?php echo addslashes( $sf['ListingId'] ?? '' ); ?>',
          'title': 'Schedule a Showing',
          'subject': '<?php echo $one_line_address_add_slashes; ?> - MLS# <?php echo addslashes($sf['ListingId']); ?>',
          'agentName': '<?php echo addslashes($api_my_account['Name'])?>',
          'phoneRequired': <?php echo $phone_req ? 'true' : 'false'; ?>,
          'addressRequired': <?php echo $address_req ? 'true' : 'false'; ?>
          <?php if( isset($options['contact_disclaimer']) ) : ?>
			  ,'disclaimer': '<?php echo esc_js(flexmlsConnect::get_contact_disclaimer()); ?>'
		      <?php endif; ?>
        })">
          <img src='<?php echo $fmc_plugin_url ?>/assets/images/showing.png' align='absmiddle' alt='Schedule a Showing' title='Schedule a Showing' /> Schedule a Showing
        </button>
      <?php endif ?>
      <?php if ( $show_listing_lead_actions ) : ?>
      <button onclick="flexmls_connect.contactForm({
        'title': 'Ask a Question',
        'subject': '<?php echo $one_line_address_add_slashes; ?> - MLS# <?php echo addslashes($sf['ListingId'])?> ',
        'id': '<?php echo addslashes($sf['ListingId']); ?>',
        'listingId': '<?php echo addslashes( $sf['ListingId'] ?? '' ); ?>',
        'listingKey': '<?php echo addslashes( $sf['ListingKey'] ?? '' ); ?>',
        'phoneRequired': <?php echo $phone_req ? 'true' : 'false'; ?>,
        'addressRequired': <?php echo $address_req ? 'true' : 'false'; ?>
        <?php if( isset($options['contact_disclaimer']) ) : ?>
			  ,'disclaimer': '<?php echo esc_js(flexmlsConnect::get_contact_disclaimer()); ?>'
		    <?php endif; ?>
      });">
        <img src='<?php echo $fmc_plugin_url ?>/assets/images/admin_16.png' align='absmiddle' alt='Ask a Question' title='Ask a Question' />
        Ask a Question
      </button>
      <?php endif; ?>
    </div>
    <?php

    echo "<div class='flexmls_connect__success_message' id='flexmls_connect__success_message'></div>";

    echo "</div>";

    echo "<hr class='flexmls_connect__sr_divider'>";

    // hidden divs for tours and videos (colorboxes)
    echo "<div class='flexmls_connect__hidden2'></div>";
    echo "<div class='flexmls_connect__hidden3'></div>";

    // Photos
    if (isset($sf['Photos']) && is_array($sf['Photos']) && count($sf['Photos']) >= 1) {
    $main_photo_url = $sf['Photos'][0]['Uri640'];
    $main_photo_caption = htmlspecialchars($sf['Photos'][0]['Caption'], ENT_QUOTES);

      //set alt value
      if(!empty($main_photo_caption)){
        $main_photo_alt = $main_photo_caption;
      }
      elseif(!empty($sf['Photos'][0]['Name'])){
        $main_photo_alt = htmlspecialchars($sf['Photos'][0]['Name'], ENT_QUOTES);
      }
      elseif(!empty($one_line_address)){
        $main_photo_alt = $one_line_address;
      }
      else{
        $main_photo_alt = "Photo for listing #" . $sf['ListingId'];
      }

    //set title value
    $main_photo_title = "Photo for ";
    if(!empty($one_line_address)) {
      $main_photo_title .= $one_line_address . " - ";
    }
    $main_photo_title .= "Listing #" . $sf['ListingId'];

    echo "<div class='flexmls_connect__photos'>";
      echo "<div class='flexmls_connect__photo_container'>";
      echo "<img src='{$main_photo_url}' class='flexmls_connect__main_image' title='{$main_photo_title}' alt='{$main_photo_alt}' />";
      echo "</div>";

    // photo pager
    echo "<div class='flexmls_connect__photo_pager'>";

      echo "<div class='flexmls_connect__photo_switcher'>";
        echo "<button><img src='{$fmc_plugin_url}/assets/images/left.png' alt='Previous Photo' title='Previous Photo' /></button>";
        echo "&nbsp; <span>1</span> / {$count_photos} &nbsp;";
        echo "<button><img src='{$fmc_plugin_url}/assets/images/right.png' alt='Next Photo' title='Next Photo' /></button>";
      echo "</div>";

      // colobox photo popup
      echo "<button class='photo_click flexmls_connect__ld_larger_photos_link'>View Larger Photos ({$count_photos})</button>";

    echo "</div>";

    // filmstrip
    echo "<div class='flexmls_connect__filmstrip'>";
      if ($count_photos > 0) {
      $ind = 0;
        foreach ($sf['Photos'] as $p) {
          if(!empty($p['Caption'])){
            $img_alt_attr = htmlspecialchars($p['Caption'], ENT_QUOTES);
          }
          elseif(!empty($p['Name'])){
            $img_alt_attr = htmlspecialchars($p['Name'], ENT_QUOTES);
          }
          elseif(!empty($one_line_address)){
            $img_alt_attr = $one_line_address;
          }
          else{
            $img_alt_attr = "Photo for listing #" . $sf['ListingId'];
          }

          $img_title_attr = "Photo for ";
          if(!empty($one_line_address)){
            $img_title_attr .= $one_line_address . " - ";
          }
          $img_title_attr .= "Listing #" . $sf['ListingId'];

          echo "<img src='{$p['UriThumb']}' ind='{$ind}' fullsrc='{$p['UriLarge']}' alt='{$img_alt_attr}' title='{$img_title_attr}' width='65' /> ";

        $ind++;
        }
      }
    echo "</div>";
    echo "</div>";

    // hidden div for colorbox
    echo "<div class='flexmls_connect__hidden'>";
      if ($count_photos > 0) {
        foreach ($sf['Photos'] as $p) {
          echo "<a href='{$p['UriLarge']}' data-connect-ajax='true' rel='p-{$sf['ListingKey']}' title='".htmlspecialchars($p['Caption'], ENT_QUOTES)."'></a>";
        }
      }
      echo "</div>";
    }


    // Open Houses
    if ($count_openhouses > 0 && isset($sf['OpenHouses']) && is_array($sf['OpenHouses']) && isset($sf['OpenHouses'][0])) {
      $this_o = $sf['OpenHouses'][0];
      echo "<div class='flexmls_connect__sr_openhouse'><em>Open House</em> (". $this_o['Date'] ." - ". $this_o['StartTime'] ." - ". $this_o['EndTime'] .")</div>";
    }


    // Property Dscription
    if ( flexmlsConnect::is_not_blank_or_restricted( $sf['PublicRemarks'] ?? '' ) ) {
      echo "<br /><b>Property Description</b><br />";
      echo $sf['PublicRemarks'];
      echo "<br /><br />";
    }

    // Tabs
    echo "<div class='flexmls_connect__tab_div'>";
    echo "<div class='flexmls_connect__tab active' group='flexmls_connect__detail_group'>Details</div>";
   if ( isset ( $options['google_maps_api_key'] ) && $options['google_maps_api_key'] && flexmlsConnect::is_not_blank_or_restricted( $sf['Latitude'] ?? '' ) && flexmlsConnect::is_not_blank_or_restricted( $sf['Longitude'] ?? '' ) ){
        echo "<div class='flexmls_connect__tab' group='flexmls_connect__map_group'>Maps</div>";
    }
      if ( ! empty( $sf['DocumentsCount'] ?? 0 ) )
        echo "<div class='flexmls_connect__tab' group='flexmls_connect__document_group'>Documents</div>";
    echo "</div>";


    // build the Details portion of the page
    echo "<div class='flexmls_connect__tab_group' id='flexmls_connect__detail_group'>";

    // render the results now
    // Create a merged array that includes all custom fields
    $all_property_details = array();
    
    // First, add all fields from $custom_fields
    if (isset($custom_fields['Main']) && is_array($custom_fields['Main'])) {
        foreach ($custom_fields['Main'] as $section_name => $section_fields) {
         // Handle the location/tax/legal section name variations
         $normalized_section_name = $section_name;
         if (in_array(strtolower($section_name), ['location, tax & legal', 'location tax legal', 'location, legal & taxes', 'location legal taxes'])) {
           $normalized_section_name = 'Location, Tax & Legal';
         }
        
        if (!isset($all_property_details[$normalized_section_name])) {
          $all_property_details[$normalized_section_name] = array();
        }
        
        foreach ($section_fields as $field_name => $field_value) {
          if ( ! $this->should_show_custom_field_fallback( $field_name ) ) {
            continue;
          }
          $display_label = $this->resolve_listing_custom_field_label( $field_name );
          if ( is_array($field_value) ) {
            // Handle array values (like checkboxes)
            $display_values = array();
            foreach ($field_value as $val) {
              if ($val === true || $val === 1) {
                $display_values[] = $display_label;
              } elseif ($val !== false && $val !== 0) {
                $display_values[] = $val;
              }
            }
            if (!empty($display_values)) {
              $all_property_details[$normalized_section_name][] = "<b>{$display_label}:</b> " . implode(', ', $display_values);
            }
          } else {
            // Handle single values
            if ($field_value !== false && $field_value !== 0 && $field_value !== '') {
              $all_property_details[$normalized_section_name][] = "<b>{$display_label}:</b> {$field_value}";
            }
          }
        }
      }
    }
    
    // Then, add fields from $this->property_detail_values (but avoid duplicates)
    if ($this->property_detail_values && is_array($this->property_detail_values)) {
      foreach ($this->property_detail_values as $section_name => $section_fields) {
         // Handle the location/tax/legal section name variations
         $normalized_section_name = $section_name;
         if (in_array(strtolower($section_name), ['location, tax & legal', 'location tax legal', 'location, legal & taxes', 'location legal taxes'])) {
           $normalized_section_name = 'Location, Tax & Legal';
         }
        
        if (!isset($all_property_details[$normalized_section_name])) {
          $all_property_details[$normalized_section_name] = array();
        }
        
        foreach ($section_fields as $field_value) {
          $sanitized_line = $this->sanitize_property_detail_line( $field_value );
          if ( $sanitized_line === null ) {
            continue;
          }
          // Check if this field is already in the array to avoid duplicates
          if (!in_array($sanitized_line, $all_property_details[$normalized_section_name])) {
            $all_property_details[$normalized_section_name][] = $sanitized_line;
          }
        }
      }
    }
    
    // Display all the merged property details
    if (!empty($all_property_details)) {
      foreach ($all_property_details as $section_name => $section_fields) {
        if (!empty($section_fields)) {
          echo "<div class='flexmls_connect__ld_detail_table'>";
          echo "<div class='flexmls_connect__detail_header'>{$section_name}</div>";
          echo "<div class='flexmls_connect__ld_property_detail_body columns2'>";

          $details_count = 0;

          foreach ($section_fields as $value) {
            $details_count++;

            if ($details_count === 1) {
              echo "<div class='flexmls_connect__ld_property_detail_row'>";
            }
            echo "<div class='flexmls_connect__ld_property_detail'>{$value}</div>";

            if ($details_count === 2) {
              echo "</div>"; // end row
              $details_count = 0;
            }
          }
          if ($details_count === 1) {
            // details ended earlier without closing the last row
            echo "</div>";
          }
          echo "</div>"; // end details body
          echo "</div>"; // end details table
        }
      }
    }

    echo "<div class='flexmls_connect__ld_detail_table'>";
      echo "<div class='flexmls_connect__detail_header'>Property Features</div>";
      echo "<div class='flexmls_connect__ld_property_detail_body'>";

        foreach ($property_features_values as $k => $v) {
          $value = "<b>".$k.": </b>";
          foreach($v as $x){
            $value .= $x."; ";
          }
          $value = trim($value,"; ");

          echo "<div class='flexmls_connect__ld_property_detail_row'>";
            echo "<div class='flexmls_connect__ld_property_detail'>{$value}</div>";
          echo "</div>";
        }
      echo "</div>";
    echo "</div>";

    if ( flexmlsConnect::is_not_blank_or_restricted( $sf['Supplement'] ?? '' ) ) {
      echo "<div class='flexmls_connect__ld_detail_table'>";
        echo "<div class='flexmls_connect__detail_header'>Supplements</div>";
        echo "<div class='flexmls_connect__ld_property_detail_body'>";
          echo "<div class='flexmls_connect__ld_property_detail_row'>";
            echo "<div class='flexmls_connect__ld_property_detail'>{$sf["Supplement"]}</div>";
          echo "</div>";
        echo "</div>";
      echo "</div>";
    }

    // build the Room Information portion of the page

    if ( count( $sf['Rooms'] ?? array() ) > 0 ) {
      $room_count = isset($room_values[0]) ? count($room_values[0]) : false;
      if ($room_count) {
        echo "<div class='flexmls_connect__detail_header'>Room Information</div>";
        echo "<table width='100%'>";
        echo "  <tr>";
        foreach ($room_names as $room){
          echo "    <td><b>{$room}</b></td>";
        }
        echo "  </tr>";

        for ($x = 0; $x < $room_count; $x++)
        {
          echo "  <tr " . ($x % 2 == 0 ? "class='flexmls_connect__sr_zebra_on'" : "") . ">";
          for ($i = 0; $i < count($room_values); $i++){
            echo "<td>{$room_values[$i][$x]}</td>";
          }
          echo "</tr>";
        }
        echo "</table>";
      }

      echo "</div>";

      }

     echo "</div>";

      // map details, if present
      if ( isset ( $options['google_maps_api_key'] ) && $options['google_maps_api_key'] && flexmlsConnect::is_not_blank_or_restricted( $sf['Latitude'] ?? '' ) && flexmlsConnect::is_not_blank_or_restricted( $sf['Longitude'] ?? '' ) ){
      echo "<div class='flexmls_connect__tab_group' id='flexmls_connect__map_group'>
        <div id='flexmls_connect__map_canvas' latitude='{$sf['Latitude']}' longitude='{$sf['Longitude']}' data-fmc-map-lazy='1'></div>
        </div>";
      \FlexMLS\Admin\Enqueue::print_listing_detail_map_lazy_config_script( $options );
      }


      //Documents tab
      if ( ! empty( $sf['DocumentsCount'] ?? 0 ) )
      {

        echo "<div class='flexmls_connect__tab_group' id='flexmls_connect__document_group' style='display:none'>";
        echo "<div class='flexmls_connect__detail_header'>Listing Documents</div>";
        echo "<table>";

        //Image extensions to show colorbox for
        $fmc_colorbox_extensions = array('gif', 'png');

        foreach ($sf['Documents'] as $fmc_document){
          if ($fmc_document['Privacy']=='Public'){
            echo "<tr class=flexmls_connect__zebra><td>";
            $fmc_extension = explode('.',$fmc_document['Uri']);
            $fmc_extension = ($fmc_extension[count($fmc_extension)-1]);
            // Default opens via .fmc_document_pdf click handler (window.open).
            $fmc_file_image = $fmc_plugin_url . '/assets/images/docs_16.gif';
            $fmc_docs_class = "class='fmc_document_pdf'";
            if ($fmc_extension == 'pdf'){
              $fmc_file_image = $fmc_plugin_url . '/assets/images/pdf-tiny.gif';
              $fmc_docs_class = "class='fmc_document_pdf'";
            }
            elseif (in_array($fmc_extension, $fmc_colorbox_extensions)){
              $fmc_file_image = $fmc_plugin_url . '/assets/images/image_16.gif';
              $fmc_docs_class = "class='fmc_document_colorbox'";
            }
            echo "<a $fmc_docs_class value={$fmc_document['Uri']}><img src='{$fmc_file_image}' align='absmiddle' alt='View Document' title='View Document' /> {$fmc_document['Name']} </a>";

            echo "</td></tr>";
          }

        }
        echo "</table>";
        echo "</div>";
      }


      echo "  <hr class='flexmls_connect__sr_divider'>";

      // Compliance: IDX logo first, then listing office / agent / selling office lines
      echo "<div class='flexmls_connect__ld_compliance'>";
      fmcSearchResults::compliance_label( $record, "Detail" );

      if ( flexmlsConnect::mls_requires_office_name_in_listing_details() ) {
        $listing_office_label = flexmlsConnect::listing_detail_list_office_label_for_v1_markup( $sf );
        echo "<div class='flexmls_connect__ld_office_name'>";
        echo "<span class='flexmls_connect__bold_label'>" . esc_html( $listing_office_label ) . "</span>";
        echo esc_html( $sf['ListOfficeName'] ?? '' );
        echo "</div>";
      }

      if ( flexmlsConnect::mls_requires_agent_name_in_listing_details() ) {
        echo "<div class='flexmls_connect__ld_agent_info'>";
        echo "<span class='flexmls_connect__bold_label'>Listing Agent: </span>";
        echo esc_html( $sf['ListAgentName'] ?? '' );

        if ( flexmlsConnect::mls_requires_agent_phone_in_listing_details() ) {
          $phone_number = flexmlsConnect::get_agent_phone_with_fallback( $sf, 'detail' );
          if ( ! empty( $phone_number ) ) {
            echo "<br/>" . esc_html( $phone_number );
          }
        }

        if ( flexmlsConnect::mls_requires_agent_email_in_listing_details() ) {
          // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- antispambot() emits HTML entities to deter email harvesters; esc_html() would double-encode and break it.
          echo " | " . antispambot( sanitize_email( $sf['ListAgentEmail'] ?? '' ) );
        }
        echo "</div>";
      }

      foreach ( $compList as $reqs ) {
        if ( is_array( $reqs ) && isset( $reqs[0], $reqs[1] ) && $reqs[0] === flexmlsConnect::LISTING_DETAIL_SELLING_OFFICE_LABEL && flexmlsConnect::is_not_blank_or_restricted( $reqs[1] ) ) {
          echo "<div class='flexmls_connect__ld_selling_office_name'>";
          echo "<span class='flexmls_connect__bold_label'>" . esc_html( flexmlsConnect::LISTING_DETAIL_SELLING_OFFICE_LABEL . ' ' ) . "</span>";
          echo esc_html( $reqs[1] );
          echo "</div>";
        }
      }
      echo "</div>";

    // SourceMLS.org verification badge
    echo $this->render_source_mls_badge( $sf, 'flexmls_connect__source_mls_badge');

    // disclaimer
      echo "  <div class='flexmls_connect__idx_disclosure_text'>";

  if ( ! flexmlsConnect::listing_detail_uses_ny_state_rules( $sf ) ) {
      foreach ($compList as $reqs){
          if (is_array($reqs) && isset($reqs[1]) && flexmlsConnect::is_not_blank_or_restricted($reqs[1])){
              if (isset($reqs[0]) && $reqs[0] == 'LOGO'){
                  // Skip logo display here - handled by compliance section
                  continue;
                }
              // Skip office and agent info if already handled by dedicated sections

              if (isset($reqs[0]) && $reqs[0] != 'Listing Office:' && $reqs[0] != 'Listing Courtesy of' && $reqs[0] != 'Listing Agent:' && $reqs[0] != flexmlsConnect::LISTING_DETAIL_SELLING_OFFICE_LABEL && ! ( flexmlsConnect::mls_requires_agent_name_in_listing_details() && ( $reqs[0] === 'Agent Phone:' || $reqs[0] === 'Agent Email:' ) )) {
                if ( stripos( (string) $reqs[0], 'email' ) !== false ) {
                  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- antispambot() emits HTML entities to deter email harvesters; esc_html() would double-encode and break it.
                  echo "<p>" . esc_html( $reqs[0] ) . " " . antispambot( sanitize_email( $reqs[1] ) ) . "</p>";
                } else {
                  echo "<p>" . esc_html( $reqs[0] ) . " " . esc_html( $reqs[1] ) . "</p>";
                }
              }
          }
      }
  }
?>
  <?php if ( array_key_exists( 'CompensationDisclaimer', $sf ) ) : ?>
    <?php if ( flexmlsConnect::is_not_blank_or_restricted( $sf['CompensationDisclaimer'] ) ) : ?>
    <hr />
    <div class="compensation-disclaimer">
      <?php echo $sf['CompensationDisclaimer']; ?>
    </div>
    <hr />
    <?php endif; ?>
  <?php endif; ?>
<?php
      echo "<p>";
      echo flexmlsConnect::get_big_idx_disclosure_text();
      echo "</p><hr />";
?>

<?php if( flexmlsConnect::NAR_broker_attribution( $sf ) ) : ?>
      <div class='listing-req'>Broker Attribution: 
        <?php echo flexmlsConnect::NAR_broker_attribution( $sf ); ?>
      </div>
      <hr />
      <?php endif; ?>

    <div class="fbs-branding" style="text-align: center;">
    <?php echo flexmlsConnect::fbs_products_branding_link(); ?>
    </div>
<?php
      echo "</div>";

  // end
    $content = ob_get_contents();
    ob_end_clean();

    return $content;
  }

  function has_previous_listing() {
    return ( flexmlsConnect::wp_input_get('p') == 'y' ) ? true : false;
  }

  function has_next_listing() {
    return ( flexmlsConnect::wp_input_get('n') == 'y' ) ? true : false;
  }

  function browse_next_url() {
    if ( ! is_array( $this->listing_data ) || ! isset( $this->listing_data['StandardFields']['ListingId'] ) ) {
      return '';
    }
    $link_criteria = $this->search_criteria;
    $link_criteria['id'] = $this->listing_data['StandardFields']['ListingId'];
    return flexmlsConnect::make_nice_tag_url('next-listing', $link_criteria, $this->type);
  }

  function browse_previous_url() {
    if ( ! is_array( $this->listing_data ) || ! isset( $this->listing_data['StandardFields']['ListingId'] ) ) {
      return '';
    }
    $link_criteria = $this->search_criteria;
    $link_criteria['id'] = $this->listing_data['StandardFields']['ListingId'];
    return flexmlsConnect::make_nice_tag_url('prev-listing', $link_criteria,$this->type);
  }

  function wp_meta_description_tag() {
    if ( $this->seo_plugin_outputs_description() ) {
      return;
    }
    $description = $this->listing_description( 160 );
    if ( '' === $description ) {
      $description = get_bloginfo( 'description' );
    }
    echo "<meta name='description' content='" . esc_attr( $description ) . "'>" . PHP_EOL;
  }

  /**
   * Whether an active SEO plugin prints its own meta description (fed by seo_plugin_description()).
   */
  private function seo_plugin_outputs_description() {
    $active = defined( 'WPSEO_VERSION' )
      || class_exists( 'RankMath' )
      || defined( 'AIOSEO_VERSION' )
      || defined( 'SEOPRESS_VERSION' )
      || defined( 'THE_SEO_FRAMEWORK_VERSION' );
    return (bool) apply_filters( 'flexmls_seo_plugin_outputs_description', $active );
  }

  function seo_plugin_description( $description ) {
    if ( ! is_array( $this->listing_data ) ) {
      return $description;
    }
    $listing_description = $this->listing_description( 160 );
    return ( '' !== $listing_description ) ? $listing_description : $description;
  }

  /**
   * Listing title without the site name, e.g. "123 Main St, City, ST 12345 (MLS# 123)".
   */
  private function listing_seo_title() {
    return (string) apply_filters( 'flexmls_listing_seo_title', flexmlsConnect::make_nice_address_title( $this->listing_data ), $this->listing_data );
  }

  function seo_plugin_full_title( $title ) {
    if ( ! is_array( $this->listing_data ) ) {
      return $title;
    }
    $parts = apply_filters( 'document_title_parts', array(
      'title' => $this->listing_seo_title(),
      'site'  => get_bloginfo( 'name' ),
    ) );
    $sep = apply_filters( 'document_title_separator', '-' );
    return capital_P_dangit( implode( " $sep ", array_filter( $parts ) ) );
  }

  function seo_plugin_title_without_site_name( $title ) {
    return is_array( $this->listing_data ) ? $this->listing_seo_title() : $title;
  }

  /**
   * Listing description for meta/OpenGraph tags: public remarks when available, otherwise a
   * generated summary. Truncated at a word boundary to $max_length characters.
   */
  private function listing_description( $max_length ) {
    if ( ! is_array( $this->listing_data ) ) {
      return '';
    }
    $sf = isset( $this->listing_data['StandardFields'] ) && is_array( $this->listing_data['StandardFields'] ) ? $this->listing_data['StandardFields'] : array();

    $remarks = isset( $sf['PublicRemarks'] ) ? $sf['PublicRemarks'] : '';
    $description = flexmlsConnect::is_not_blank_or_restricted( $remarks ) ? $remarks : $this->generated_listing_summary( $sf );
    $description = apply_filters( 'flexmls_listing_meta_description', $description, $this->listing_data, $max_length );

    return $this->truncate_at_word( $description, $max_length );
  }

  /**
   * e.g. "Residential Lease: 3 bed, 2 bath, 1,850 sq ft at 123 Main St, City, ST 12345. Listed at $2,100. MLS# 123."
   */
  private function generated_listing_summary( $sf ) {
    $features = array();
    if ( flexmlsConnect::is_not_blank_or_restricted( $sf['BedsTotal'] ?? '' ) ) {
      $features[] = $sf['BedsTotal'] . ' bed';
    }
    if ( flexmlsConnect::is_not_blank_or_restricted( $sf['BathsTotal'] ?? '' ) ) {
      $features[] = ( 0 + $sf['BathsTotal'] ) . ' bath';
    }
    $sqft = flexmlsConnect::is_not_blank_or_restricted( $sf['BuildingAreaTotal'] ?? '' ) ? $sf['BuildingAreaTotal'] : ( $sf['LivingArea'] ?? '' );
    if ( flexmlsConnect::is_not_blank_or_restricted( $sqft ) && is_numeric( $sqft ) ) {
      $features[] = number_format( (float) $sqft ) . ' sq ft';
    } elseif ( flexmlsConnect::is_not_blank_or_restricted( $sf['LotSizeAcres'] ?? '' ) && is_numeric( $sf['LotSizeAcres'] ) ) {
      $features[] = ( 0 + $sf['LotSizeAcres'] ) . ' acre';
    }

    // Avoid "for sale"/"for rent": the property type label (e.g. "Residential Lease") says which it is.
    $type = flexmlsConnect::listing_property_type_label( $this->listing_data );
    if ( '' !== $type ) {
      $summary = $features ? $type . ': ' . implode( ', ', $features ) : $type;
    } else {
      $summary = $features ? implode( ', ', $features ) . ' property' : 'Property';
    }

    list( $street, $locality ) = flexmlsConnect::format_listing_street_address( $this->listing_data );
    if ( '' !== $street ) {
      $summary .= ' at ' . $street . ( '' !== $locality ? ', ' . $locality : '' );
    } elseif ( '' !== $locality ) {
      $summary .= ' in ' . $locality;
    }
    $summary .= '.';

    $price = flexmlsConnect::format_listing_standard_price_display( $sf );
    if ( '' !== $price ) {
      $summary .= ( ( $sf['StandardStatus'] ?? '' ) === 'Closed' ? ' Last listed at ' : ' Listed at ' ) . $price . '.';
    }
    if ( ! empty( $sf['ListingId'] ) ) {
      $summary .= ' MLS# ' . $sf['ListingId'] . '.';
    }
    return $summary;
  }

  private function truncate_at_word( $text, $max_length ) {
    $text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ) );
    if ( mb_strlen( $text ) <= $max_length ) {
      return $text;
    }
    $cut = mb_substr( $text, 0, $max_length - 1 );
    $last_space = mb_strrpos( $cut, ' ' );
    if ( false !== $last_space && $last_space > $max_length / 2 ) {
      $cut = mb_substr( $cut, 0, $last_space );
    }
    return rtrim( $cut, " \t,;:.-" ) . '…';
  }

  function wp_robots_noindex_listing($robots) {
    $link_criteria_mls_status = ( is_array( $this->listing_data ) && isset( $this->listing_data['StandardFields']['StandardStatus'] ) ) ? $this->listing_data['StandardFields']['StandardStatus'] : '';
    $is_unavailable = ! isset( $this->listing_data ) || ! is_array( $this->listing_data );
    $is_closed = ( $link_criteria_mls_status == 'Closed' && get_option( 'blog_public' ) != 0 );
    if ( $is_unavailable || $is_closed ) {
      $robots['noindex'] = true;
      if ( get_option( 'blog_public' ) != 0 ) {
        $robots['follow'] = true;
        unset( $robots['nofollow'] );
      }
    }
    return $robots;
  }

  /**
   * Build field-key => Label map from Spark customfields metadata (cached via API client).
   */
  private function build_custom_field_label_map() {
    if ( $this->custom_field_label_map !== null ) {
      return $this->custom_field_label_map;
    }

    $this->custom_field_label_map = array();
    $groups = $this->api->GetCustomFields();
    if ( ! is_array( $groups ) ) {
      return $this->custom_field_label_map;
    }

    foreach ( $groups as $group_entry ) {
      if ( ! is_array( $group_entry ) ) {
        continue;
      }
      foreach ( $group_entry as $group_data ) {
        if ( ! is_array( $group_data ) || ! isset( $group_data['Fields'] ) || ! is_array( $group_data['Fields'] ) ) {
          continue;
        }
        foreach ( $group_data['Fields'] as $field_key => $field_meta ) {
          if ( is_array( $field_meta ) && isset( $field_meta['Label'] ) && flexmlsConnect::is_not_blank_or_restricted( $field_meta['Label'] ) ) {
            $this->custom_field_label_map[ $field_key ] = $field_meta['Label'];
          }
        }
      }
    }

    $this->custom_field_label_map = apply_filters( 'flexmls_custom_field_label_map', $this->custom_field_label_map );
    return $this->custom_field_label_map;
  }

  /**
   * Whether a field key or candidate label is an unlabeled internal custom field (e.g. userdefined76).
   */
  private function is_unlabeled_internal_custom_field( $field_key, $candidate_label = null ) {
    $field_key = (string) $field_key;
    if ( $candidate_label === null || $candidate_label === '' ) {
      return (bool) preg_match( '/^userdefined\d+$/i', $field_key );
    }
    $candidate_label = (string) $candidate_label;
    if ( preg_match( '/^userdefined\d+$/i', $candidate_label ) ) {
      return true;
    }
    if ( preg_match( '/^userdefined\d+$/i', $field_key ) && strcasecmp( $candidate_label, $field_key ) === 0 ) {
      return true;
    }
    return false;
  }

  /**
   * Resolve a listing custom field key to a display label, or null when it should be hidden.
   *
   * @param string      $field_key        Internal API field key or listing payload key.
   * @param string|null $field_order_label Optional label from MLS field order metadata.
   */
  private function resolve_listing_custom_field_label( $field_key, $field_order_label = null ) {
    $field_key = (string) $field_key;
    $map = $this->build_custom_field_label_map();

    if ( isset( $map[ $field_key ] ) ) {
      $meta_label = $map[ $field_key ];
      if ( ! $this->is_unlabeled_internal_custom_field( $field_key, $meta_label ) ) {
        return $meta_label;
      }
    }

    if ( $field_order_label !== null && flexmlsConnect::is_not_blank_or_restricted( $field_order_label ) ) {
      if ( ! $this->is_unlabeled_internal_custom_field( $field_key, $field_order_label ) ) {
        return (string) $field_order_label;
      }
    }

    if ( $this->is_unlabeled_internal_custom_field( $field_key, $field_key ) ) {
      return null;
    }

    return $field_key;
  }

  /**
   * Resolve display label for a field-order custom field entry.
   */
  private function resolve_field_order_custom_field_label( $property ) {
    $field_key = ! empty( $property['Field'] ) ? $property['Field'] : ( $property['Label'] ?? '' );
    $field_order_label = isset( $property['Label'] ) ? $property['Label'] : null;
    return $this->resolve_listing_custom_field_label( $field_key, $field_order_label );
  }

  /**
   * Resolve a detail-row label; null means the row should not be displayed.
   */
  private function resolve_listing_detail_label( $label, $field_key = null ) {
    $lookup_key = ( $field_key !== null && $field_key !== '' ) ? $field_key : $label;
    return $this->resolve_listing_custom_field_label( $lookup_key, $label );
  }

  /**
   * Rewrite or drop a pre-rendered detail line when the label is an internal field key.
   *
   * @return string|null Sanitized HTML line, or null to omit.
   */
  private function sanitize_property_detail_line( $line ) {
    if ( preg_match( '/<b>\s*([^<]+)\s*:<\/b>\s*(.*)/s', trim( $line ), $m ) ) {
      $label = trim( $m[1] );
      $value = trim( $m[2] );
    } elseif ( preg_match( '/^([^:]+):\s*(.*)$/s', trim( strip_tags( $line ) ), $m ) ) {
      $label = trim( $m[1] );
      $value = trim( $m[2] );
    } else {
      return $line;
    }

    $resolved_label = $this->resolve_listing_detail_label( $label );
    if ( $resolved_label === null ) {
      return null;
    }

    return '<b>' . $resolved_label . ':</b> ' . $value;
  }

  /**
   * Whether a custom field should appear in the fallback (non-field-order) detail loop.
   */
  private function should_show_custom_field_fallback( $field_key ) {
    if ( isset( $this->field_order_custom_field_keys[ strtolower( (string) $field_key ) ] ) ) {
      return false;
    }
    $display_label = $this->resolve_listing_custom_field_label( $field_key );
    if ( $display_label === null ) {
      return false;
    }
    return (bool) apply_filters( 'flexmls_listing_detail_show_custom_field', true, $field_key, $display_label );
  }

  /**
   * Track custom field keys declared in MLS field order so fallback does not duplicate them.
   */
  private function track_field_order_custom_field_key( $property ) {
    foreach ( array( 'Field', 'Label' ) as $prop_key ) {
      if ( ! empty( $property[ $prop_key ] ) ) {
        $this->field_order_custom_field_keys[ strtolower( (string) $property[ $prop_key ] ) ] = true;
      }
    }
  }

  /**
   * Look up a custom field value by Field Order Label and/or internal Field key.
   */
  private function get_custom_field_section_value( $custom_fields, $domain, $section, $property ) {
    if ( ! isset( $custom_fields[ $domain ][ $section ] ) || ! is_array( $custom_fields[ $domain ][ $section ] ) ) {
      return null;
    }

    $section_fields = $custom_fields[ $domain ][ $section ];
    $lookup_keys = array();
    if ( ! empty( $property['Label'] ) ) {
      $lookup_keys[] = $property['Label'];
    }
    if ( ! empty( $property['Field'] ) && $property['Field'] !== ( $property['Label'] ?? '' ) ) {
      $lookup_keys[] = $property['Field'];
    }

    foreach ( $lookup_keys as $key ) {
      if ( array_key_exists( $key, $section_fields ) ) {
        return $section_fields[ $key ];
      }
    }

    return null;
  }

  /**
   * Adds lines to $this->$property_detail_values. The line will only be added
   * if it doesn't already exist.
   *
   * @param $element The element that should be added. Can be array or string.
   * @param $label The label that should precede the element.
   * @param $field_group The group that this line should be added to.
   */
  private function add_property_detail_value($element, $label, $field_group) {

    if ( is_array($element) ){
      foreach ( $element as $value) {
        $this->add_property_detail_value($value, $label, $field_group);
      }
    } else {

      if(!is_array($this->property_detail_values)){
        $this->property_detail_values = Array();
      }

      $line = "<b>".$label.":</b> " . $element;
      if( !array_key_exists($field_group, $this->property_detail_values) or
          is_array($this->property_detail_values) && !in_array($line, $this->property_detail_values[$field_group]) ) {
        $this->property_detail_values[$field_group][] = $line;
      }
    }
  }

  /**
   * Renders the SourceMLS.org verification badge when SourceMLSURL is present.
   *
   * @param array $sf StandardFields from the listing record.
   * @param string|null $wrapper_class Optional CSS class(es) for a wrapping div (e.g. for v2 template).
   * @return string HTML for the badge, or empty string if not applicable.
   */
  function render_source_mls_badge( $sf, $wrapper_class = null ) {
    if ( ! isset( $sf['SourceMLSURL'] ) || ! flexmlsConnect::is_not_blank_or_restricted( $sf['SourceMLSURL'] ) ) {
      return '';
    }

    // Prefer canonical listing URL for loc to avoid leaking query params.
    $current_page_url = '';
    if ( is_array( $this->listing_data ) ) {
      $current_page_url = flexmlsConnect::make_nice_address_url( $this->listing_data );
    }

    // Fallback to the current request path when listing_data is unavailable.
    if ( '' === $current_page_url ) {
      $scheme = is_ssl() ? 'https' : 'http';
      $host = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : '';
      $path = isset( $_SERVER['REQUEST_URI'] ) ? strtok( (string) $_SERVER['REQUEST_URI'], '?' ) : '';
      $current_page_url = $scheme . '://' . $host . $path;
    }

    $source_mls_url = esc_url_raw( $sf['SourceMLSURL'] );
    if ( '' === $source_mls_url ) {
      return '';
    }

    $img_url = esc_url( $source_mls_url . '.png?loc=' . rawurlencode( $current_page_url ) );
    $img = '<img src="' . $img_url . '" width="132" height="60" alt="Source MLS Verified">';
    if ( $wrapper_class !== null && $wrapper_class !== '' ) {
      return '<div class="' . esc_attr( $wrapper_class ) . '">' . $img . '</div>';
    }
    return $img;
  }

  /**
   * Renders the Flexmls/FBS products branding link (e.g. for disclosure section).
   *
   * @return string HTML for the branding link.
   */
  function render_flexmls_branding() {
    return flexmlsConnect::fbs_products_branding_link();
  }

  function wpseo_title( $title ){
    return $this->seo_plugin_full_title( $title );
  }

  function wpseo_canonical() {
    // Disable the Yoast canonical tag. We add our own in flexmlsConnectPage::rel_canonical()
    return false;
  }

  function rankmath_canonical() {
    // Disable RankMath canonical tag. We add our own in flexmlsConnectPage::rel_canonical()
    return false;
  }

  function aioseo_canonical() {
    // Disable All in One SEO canonical tag. We add our own in flexmlsConnectPage::rel_canonical()
    return false;
  }

  function seo_framework_canonical() {
    // Disable The SEO Framework canonical tag. We add our own in flexmlsConnectPage::rel_canonical()
    return false;
  }

  function seopress_canonical() {
    // Disable SEOPress canonical tag. We add our own in flexmlsConnectPage::rel_canonical()
    return false;
  }

  function open_graph_tags() {
    if ( ! is_array( $this->listing_data ) ) {
      return;
    }
    $site_name = get_bloginfo('name');
    $title = flexmlsConnect::make_nice_address_title($this->listing_data);
    $sf = ( is_array($this->listing_data) && isset($this->listing_data['StandardFields']) && is_array($this->listing_data['StandardFields']) )
      ? $this->listing_data['StandardFields']
      : [];
    
    // Get the primary listing image
    $thumbnail = '';
    $thumbnail_alt = '';
    if ( isset($this->listing_data['StandardFields']['Photos']) && is_array($this->listing_data['StandardFields']['Photos']) && isset($this->listing_data['StandardFields']['Photos'][0]) ) {
      $thumbnail = $this->listing_data['StandardFields']['Photos'][0]['Uri1280'];
      // Use photo caption, name, or address as alt text
      if ( !empty($this->listing_data['StandardFields']['Photos'][0]['Caption']) ) {
        $thumbnail_alt = esc_attr($this->listing_data['StandardFields']['Photos'][0]['Caption']);
      } elseif ( !empty($this->listing_data['StandardFields']['Photos'][0]['Name']) ) {
        $thumbnail_alt = esc_attr($this->listing_data['StandardFields']['Photos'][0]['Name']);
      } else {
        $thumbnail_alt = esc_attr($title);
      }
    }
    
    $description = $this->listing_description( 200 );
    $url = flexmlsConnect::make_nice_address_url($this->listing_data);
    
    // Get locale (default to en_US, but can be filtered)
    $locale = apply_filters( 'flexmls_opengraph_locale', get_locale() );
    // Ensure locale format is correct (e.g., en_US instead of en_US.UTF-8)
    if ( strpos( $locale, '.' ) !== false ) {
      $locale = substr( $locale, 0, strpos( $locale, '.' ) );
    }
    // Convert to format like en_US (underscore, not hyphen)
    $locale = str_replace( '-', '_', $locale );
    
    // Get listing price for OpenGraph price tags
    $price_amount = '';
    $price_currency = 'USD'; // Default to USD, can be filtered
    $price_currency = apply_filters( 'flexmls_opengraph_price_currency', $price_currency );
    
    if ( isset( $sf['CurrentPricePublic'] ) && flexmlsConnect::is_not_blank_or_restricted( $sf['CurrentPricePublic'] ) ) {
      $price_amount = preg_replace( '/[^0-9]/', '', $sf['CurrentPricePublic'] );
    } elseif ( isset( $sf['ListPrice'] ) && flexmlsConnect::is_not_blank_or_restricted( $sf['ListPrice'] ) ) {
      $price_amount = preg_replace( '/[^0-9]/', '', $sf['ListPrice'] );
    } elseif ( isset( $sf['ClosePrice'] ) && isset( $sf['MlsStatus'] ) && flexmlsConnect::is_not_blank_or_restricted( $sf['ClosePrice'] ) && $sf['MlsStatus'] == 'Closed' ) {
      $price_amount = preg_replace( '/[^0-9]/', '', $sf['ClosePrice'] );
    }

    echo "<!-- Flexmls® IDX WordPress Plugin - OpenGraph Tags for Listing Detail pages -->" . PHP_EOL;
    
    // Essential OpenGraph tags
    echo "<meta property='og:site_name' content='" . esc_attr($site_name) . "' />" . PHP_EOL;
    echo "<meta property='og:title' content='" . esc_attr($title) . "' />" . PHP_EOL;
    echo "<meta property='og:description' content=\"" . esc_attr($description) . "\" />" . PHP_EOL;
    echo "<meta property='og:url' content='" . esc_url($url) . "' />" . PHP_EOL;
    echo "<meta property='og:type' content='website' />" . PHP_EOL;
    echo "<meta property='og:locale' content='" . esc_attr($locale) . "' />" . PHP_EOL;
    
    // Image tags with enhanced metadata
    if ( !empty($thumbnail) ) {
      echo "<meta property='og:image' content='" . esc_url($thumbnail) . "' />" . PHP_EOL;
      echo "<meta property='og:image:secure_url' content='" . esc_url($thumbnail) . "' />" . PHP_EOL;
      if ( !empty($thumbnail_alt) ) {
        echo "<meta property='og:image:alt' content='" . $thumbnail_alt . "' />" . PHP_EOL;
      }
    }
    
    // Price information (very useful for real estate listings)
    if ( !empty($price_amount) ) {
      echo "<meta property='product:price:amount' content='" . esc_attr($price_amount) . "' />" . PHP_EOL;
      echo "<meta property='product:price:currency' content='" . esc_attr($price_currency) . "' />" . PHP_EOL;
    }
    
    // Twitter Card tags
    echo "<meta name='twitter:card' content='summary_large_image' />" . PHP_EOL;
    echo "<meta name='twitter:title' content='" . esc_attr($title) . "' />" . PHP_EOL;
    echo "<meta name='twitter:description' content=\"" . esc_attr($description) . "\" />" . PHP_EOL;
    if ( !empty($thumbnail) ) {
      echo "<meta name='twitter:image' content='" . esc_url($thumbnail) . "' />" . PHP_EOL;
      if ( !empty($thumbnail_alt) ) {
        echo "<meta name='twitter:image:alt' content='" . $thumbnail_alt . "' />" . PHP_EOL;
      }
    }
    
    // Optional Twitter tags (can be set via filters if needed)
    $twitter_site = apply_filters( 'flexmls_twitter_site', '' );
    if ( !empty($twitter_site) ) {
      echo "<meta name='twitter:site' content='" . esc_attr($twitter_site) . "' />" . PHP_EOL;
    }
    
    $twitter_creator = apply_filters( 'flexmls_twitter_creator', '' );
    if ( !empty($twitter_creator) ) {
      echo "<meta name='twitter:creator' content='" . esc_attr($twitter_creator) . "' />" . PHP_EOL;
    }
    
    echo "<!-- / Flexmls® IDX WordPress Plugin -->" . PHP_EOL;
  }

  function filter_presenters( $presenters ) {
    if ( ! $this->is_listing_detail_page() ) {
      return $presenters;
    }

    // Filter out all OpenGraph and Twitter Card presenters from Yoast
    if ( is_array( $presenters ) ) {
      foreach ( $presenters as $key => $presenter ) {
        // Check if presenter is an OpenGraph presenter
        if ( is_object( $presenter ) && (
          $presenter instanceof \Yoast\WP\SEO\Presenters\Open_Graph\Title_Presenter ||
          $presenter instanceof \Yoast\WP\SEO\Presenters\Open_Graph\Description_Presenter ||
          $presenter instanceof \Yoast\WP\SEO\Presenters\Open_Graph\Image_Presenter ||
          $presenter instanceof \Yoast\WP\SEO\Presenters\Open_Graph\Url_Presenter ||
          $presenter instanceof \Yoast\WP\SEO\Presenters\Open_Graph\Type_Presenter ||
          $presenter instanceof \Yoast\WP\SEO\Presenters\Open_Graph\Site_Name_Presenter ||
          $presenter instanceof \Yoast\WP\SEO\Presenters\Open_Graph\Locale_Presenter ||
          strpos( get_class( $presenter ), 'Yoast\WP\SEO\Presenters\Open_Graph' ) !== false
        ) ) {
          unset( $presenters[ $key ] );
        }
        // Check if presenter is a Twitter Card presenter
        elseif ( is_object( $presenter ) && (
          $presenter instanceof \Yoast\WP\SEO\Presenters\Twitter\Card_Presenter ||
          $presenter instanceof \Yoast\WP\SEO\Presenters\Twitter\Title_Presenter ||
          $presenter instanceof \Yoast\WP\SEO\Presenters\Twitter\Description_Presenter ||
          $presenter instanceof \Yoast\WP\SEO\Presenters\Twitter\Image_Presenter ||
          strpos( get_class( $presenter ), 'Yoast\WP\SEO\Presenters\Twitter' ) !== false
        ) ) {
          unset( $presenters[ $key ] );
        }
      }
    }

    return $presenters;
  }

  /**
   * Check if we're on a listing detail page
   * 
   * @return bool True if on listing detail page, false otherwise
   */
  private function is_listing_detail_page() {
    global $fmc_special_page_caught;
    return ( isset( $fmc_special_page_caught['type'] ) && $fmc_special_page_caught['type'] === 'listing-details' ) ||
           isset( $this->listing_data );
  }

  /**
   * Setup SEOPress OpenGraph and Twitter tag disabling
   */
  private function setup_seopress_disabling() {
    // Try multiple hooks to ensure we catch SEOPress actions early enough
    $hooks = array(
      array( 'init', 999 ),
      array( 'template_redirect', 0 ),
      array( 'wp', 0 ),
    );
    foreach ( $hooks as $hook ) {
      add_action( $hook[0], array( $this, 'remove_seopress_social_actions' ), $hook[1] );
    }
    
    // Filter individual SEOPress social meta tag values
    $seopress_filters = array(
      'seopress_social_og_title',
      'seopress_social_og_desc',
      'seopress_social_og_image',
      'seopress_social_og_url',
      'seopress_social_og_site_name',
      'seopress_social_og_locale',
      'seopress_social_og_type',
      'seopress_social_og_author',
      'seopress_social_og_publisher',
      'seopress_social_fb_pages',
      'seopress_social_fb_admins',
      'seopress_social_fb_app_id',
      'seopress_social_twitter_card',
      'seopress_social_twitter_site',
      'seopress_social_twitter_creator',
      'seopress_social_twitter_title',
      'seopress_social_twitter_desc',
      'seopress_social_twitter_image',
    );
    foreach ( $seopress_filters as $filter ) {
      add_filter( $filter, array( $this, 'disable_seopress_opengraph' ), 999 );
    }
    
    // Additional filters to completely disable SEOPress social output
    $disable_filters = array(
      'seopress_social_twitter' => '__return_false',
      'seopress_social_og' => '__return_false',
      'seopress_disable_twitter' => '__return_true',
      'seopress_disable_og' => '__return_true',
    );
    foreach ( $disable_filters as $filter => $callback ) {
      add_filter( $filter, $callback, 999 );
    }
    
    // Hook into template output to remove SEOPress tags as last resort
    add_action( 'template_redirect', array( $this, 'start_seopress_output_buffer' ), 999 );
  }

  /**
   * Disable Rank Math OpenGraph tags on listing detail pages
   */
  function disable_rankmath_opengraph() {
    if ( ! $this->is_listing_detail_page() ) {
      return;
    }
    
    remove_all_actions( 'rank_math/opengraph/facebook' );
    remove_all_actions( 'rank_math/opengraph/twitter' );
  }

  /**
   * Disable All in One SEO Facebook OpenGraph tags on listing detail pages
   */
  function disable_aioseo_facebook_tags( $facebookMeta ) {
    return $this->is_listing_detail_page() ? array() : $facebookMeta;
  }

  /**
   * Disable All in One SEO Twitter Card tags on listing detail pages
   */
  function disable_aioseo_twitter_tags( $twitterMeta ) {
    return $this->is_listing_detail_page() ? array() : $twitterMeta;
  }

  /**
   * Remove SEOPress social meta tag actions on listing detail pages
   */
  function remove_seopress_social_actions() {
    if ( ! $this->is_listing_detail_page() ) {
      return;
    }
    
    // Remove SEOPress OpenGraph and Twitter Card actions with various priorities
    // SEOPress may use different priorities, so we try common ones
    $priorities = array( 1, 10, 99, 100 );
    foreach ( $priorities as $priority ) {
      remove_action( 'wp_head', 'seopress_social_og', $priority );
      remove_action( 'wp_head', 'seopress_social_twitter', $priority );
      remove_action( 'wp_head', 'seopress_social_facebook', $priority );
    }
    
    // Also try removing by class method if SEOPress uses object-oriented approach
    if ( class_exists( 'SEOPress\Actions\Social\TwitterCard' ) ) {
      remove_action( 'wp_head', array( 'SEOPress\Actions\Social\TwitterCard', 'twitter_card' ), 1 );
    }
    if ( class_exists( 'SEOPress\Actions\Social\OpenGraph' ) ) {
      remove_action( 'wp_head', array( 'SEOPress\Actions\Social\OpenGraph', 'opengraph' ), 1 );
    }
    
    // Remove all actions that might output Twitter or OpenGraph tags
    global $wp_filter;
    if ( isset( $wp_filter['wp_head'] ) ) {
      foreach ( $wp_filter['wp_head']->callbacks as $priority => $callbacks ) {
        foreach ( $callbacks as $callback ) {
          $function = isset( $callback['function'] ) ? $callback['function'] : null;
          if ( is_string( $function ) && (
            strpos( $function, 'seopress_social_twitter' ) !== false ||
            strpos( $function, 'seopress_social_og' ) !== false ||
            strpos( $function, 'seopress_social_facebook' ) !== false
          ) ) {
            remove_action( 'wp_head', $function, $priority );
          }
        }
      }
    }
  }

  /**
   * Start output buffering to remove SEOPress social tags from final HTML
   */
  function start_seopress_output_buffer() {
    if ( ! defined( 'SEOPRESS_VERSION' ) || ! $this->is_listing_detail_page() ) {
      return;
    }
    
    ob_start( array( $this, 'remove_seopress_tags_from_output' ) );
  }

  /**
   * Remove SEOPress Twitter Card tags from output buffer, leaving the plugin's own
   * OpenGraph/Twitter block (see open_graph_tags()) untouched.
   */
  function remove_seopress_tags_from_output( $buffer ) {
    $patterns = array(
      '/<meta\s+name=["\']twitter:card["\'][^>]*\/?>/i',
      '/<meta\s+name=["\']twitter:site["\'][^>]*\/?>/i',
      '/<meta\s+name=["\']twitter:creator["\'][^>]*\/?>/i',
      '/<meta\s+name=["\']twitter:title["\'][^>]*\/?>/i',
    );

    $own_block = '/(<!-- Flexmls® IDX WordPress Plugin - OpenGraph Tags for Listing Detail pages -->.*?<!-- \/ Flexmls® IDX WordPress Plugin -->)/s';
    $segments = preg_split( $own_block, $buffer, -1, PREG_SPLIT_DELIM_CAPTURE );
    if ( ! is_array( $segments ) ) {
      return $buffer;
    }
    foreach ( $segments as $index => $segment ) {
      // Odd indexes are the captured plugin blocks.
      if ( 0 === $index % 2 ) {
        $segments[ $index ] = preg_replace( $patterns, '', $segment );
      }
    }

    return implode( '', $segments );
  }

  /**
   * Disable SEOPress OpenGraph tags on listing detail pages
   */
  function disable_seopress_opengraph( $value ) {
    return $this->is_listing_detail_page() ? false : $value;
  }

  /**
   * Disable The SEO Framework OpenGraph tags on listing detail pages
   */
  function disable_seo_framework_opengraph( $output ) {
    return $this->is_listing_detail_page() ? '' : $output;
  }

  function remove_seo_framework_social_pools( $pools ) {
    if ( ! $this->is_listing_detail_page() || ! is_array( $pools ) ) {
      return $pools;
    }
    return array_values( array_diff( $pools, array( 'Open_Graph', 'Facebook', 'Twitter' ) ) );
  }

  function remove_seo_framework_canonical( $render_data ) {
    if ( is_array( $render_data ) && isset( $render_data['canonical'] ) ) {
      unset( $render_data['canonical'] );
    }
    return $render_data;
  }

  /**
   * Disable Jetpack OpenGraph tags on listing detail pages
   */
  function disable_jetpack_opengraph( $enabled ) {
    return $this->is_listing_detail_page() ? false : $enabled;
  }

	function iframe_from_html_or_url( $html_or_url ) {
		$html_or_url = (string) $html_or_url;
		if ( strpos( $html_or_url, '<iframe' ) !== false ) {
			// Sanitize MLS-provided embed markup: keep the iframe (and simple wrappers)
			// but strip scripts, event handlers, and unsafe protocols/attributes.
			$allowed = array(
				'iframe' => array(
					'src'             => true,
					'width'           => true,
					'height'          => true,
					'title'           => true,
					'name'            => true,
					'class'           => true,
					'id'              => true,
					'style'           => true,
					'scrolling'       => true,
					'frameborder'     => true,
					'marginwidth'     => true,
					'marginheight'    => true,
					'allow'           => true,
					'allowfullscreen' => true,
					'loading'         => true,
					'referrerpolicy'  => true,
					'sandbox'         => true,
				),
				'div'  => array( 'class' => true, 'id' => true, 'style' => true ),
				'span' => array( 'class' => true, 'id' => true, 'style' => true ),
				'p'    => array( 'class' => true ),
				'br'   => array(),
			);
			return wp_kses( $html_or_url, $allowed );
		}
		return '<iframe src="' . esc_url( $html_or_url ) . '"></iframe>';
	}
}
