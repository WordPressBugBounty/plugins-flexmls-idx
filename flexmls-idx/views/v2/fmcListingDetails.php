<?php flexmlsPortalPopup::popup_portal('detail_page');
      $api_prefs = $fmc_api->GetPreferences();
      if (!is_array($api_prefs) || !isset($api_prefs['RequiredFields']) || !is_array($api_prefs['RequiredFields'])) {
        $api_prefs['RequiredFields'] = array();
      }
      $phone_req  = in_array('phone', $api_prefs['RequiredFields']);
      $options     = get_option( 'fmc_settings', array() );
      $fmc_show_listing_lead_actions = flexmlsConnect::should_show_listing_lead_ctas( $sf, $options );
      $v2_listing_photo_click_action = ( isset( $options['v2_listing_photo_click_action'] ) && in_array( $options['v2_listing_photo_click_action'], array( 'detail', 'modal' ), true ) )
        ? $options['v2_listing_photo_click_action']
        : 'modal';
      $v2_listing_photo_modal_provider = ( isset( $options['v2_listing_photo_modal_provider'] ) && in_array( $options['v2_listing_photo_modal_provider'], array( 'auto', 'cbox', 'third_party', 'none' ), true ) )
        ? $options['v2_listing_photo_modal_provider']
        : 'auto';
      $v2_listing_gallery_engine = ( isset( $options['v2_listing_gallery_engine'] ) && in_array( $options['v2_listing_gallery_engine'], array( 'mosaic', 'filmstrip', 'swiper', 'owl' ), true ) )
        ? $options['v2_listing_gallery_engine']
        : 'mosaic';
      $show_v2_photo_modal_button = ( 'modal' === $v2_listing_photo_click_action ) && ( 'none' !== $v2_listing_photo_modal_provider );
?>
<?php $listing_display_price = flexmlsConnect::format_listing_standard_price_display( $sf ); ?>
<div class="flexmls-listing-details flexmls-v2-widget flexmls-widthchange-wrapper flexmls-body-font" data-v2-photo-click-action="<?php echo esc_attr( $v2_listing_photo_click_action ); ?>" data-v2-photo-modal-provider="<?php echo esc_attr( $v2_listing_photo_modal_provider ); ?>" data-v2-gallery-engine="<?php echo esc_attr( $v2_listing_gallery_engine ); ?>">
	<?php $has_search_return = ! empty( $_GET['search_referral_url'] ); ?>
	<div class="flexmls-actions-wrapper listing-section <?php echo $has_search_return ? 'has-return-button' : ''; ?>">
		<?php if ( $has_search_return ) : ?>
			<?php 
			// Sanitize and validate the search referral URL to prevent XSS attacks
			$search_referral_url = isset( $_GET['search_referral_url'] ) ? $_GET['search_referral_url'] : '';
			
			// Get the default search URL with permalink base (e.g., /idx/search/)
			$permabase = isset( $options['permabase'] ) ? $options['permabase'] : 'idx';
			$default_search_url = get_home_url() . '/' . $permabase . '/search/';
			
			$back_to_search_link = wp_validate_redirect( $search_referral_url, $default_search_url );
			?>
			<a class="back-to-search-link flexmls-primary-color-font" href="<?php echo esc_url( $back_to_search_link ); ?>">&larr; Back to search</a>
		<?php else : ?>
			<a class="back-to-search-link flexmls-primary-color-font" href="#" style="display:none;" data-flexmls-search-return>&larr; Back to search</a>
			<script>
				( function() {
					try {
						var link = document.querySelector( '[data-flexmls-search-return]' );
						var stored = window.sessionStorage.getItem( 'flexmls_search_referral_url' );
						if ( ! link || ! stored ) {
							return;
						}
						var url = new URL( stored, window.location.href );
						if ( url.origin !== window.location.origin ) {
							return;
						}
						link.href = url.href;
						link.style.display = '';
						link.parentNode.classList.add( 'has-return-button' );
					} catch ( e ) {}
				} )();
			</script>
		<?php endif; ?>
		<?php if ( $fmc_show_listing_lead_actions ) : ?>
		<?php
		$fmc_contact_args = array(
			'title'         => 'Contact agent',
			'subject'       => $one_line_address . ' - MLS# ' . ( $sf['ListingId'] ?? '' ) . ' ',
			'phoneRequired' => (bool) $phone_req,
			'id'            => $sf['ListingId'] ?? '',
			'listingId'     => $sf['ListingId'] ?? '',
			'listingKey'    => $sf['ListingKey'] ?? '',
		);
		if ( isset( $options['contact_disclaimer'] ) ) {
			$fmc_contact_args['disclaimer'] = flexmlsConnect::get_contact_disclaimer();
		}
		?>
		<button type="button" class="flexmls-btn flexmls-btn-primary flexmls-primary-color-background" data-flexmls-contact="<?php echo esc_attr( wp_json_encode( $fmc_contact_args ) ); ?>">
			Contact agent
		</button>
		<div class="flexmls_connect__success_message" id="flexmls_connect__success_message<?php echo esc_attr( $sf['ListingId'] ); ?>" role="status" aria-live="polite"></div>
		<?php endif; ?>
	</div>
	<div class="top-info-wrapper listing-section">
		<div class="title-and-details-wrapper">
			<div class="title-and-status-wrapper">
				<?php
				$fmc_settings_address_heading = get_option( 'fmc_settings' );
				$address_heading_tag = ( is_array( $fmc_settings_address_heading ) && ! empty( $fmc_settings_address_heading['listing_detail_address_h1'] ) ) ? 'h1' : 'h2';
				$address_heading_tag = apply_filters( 'flexmls_listing_detail_address_heading_tag', $address_heading_tag, $record );
				if ( ! in_array( $address_heading_tag, array( 'h1', 'h2', 'h3', 'div' ), true ) ) {
					$address_heading_tag = 'h2';
				}
				?>
				<<?php echo $address_heading_tag; ?> class="property-title flexmls-title-largest flexmls-primary-color-font flexmls-heading-font"><?php echo esc_html( $one_line_address ); ?></<?php echo $address_heading_tag; ?>>

				<?php if ( ! empty( $sf['OnMarketDate'] ?? '' ) ) : ?>
					<?php if ( strtotime( $sf['OnMarketDate'] ) > strtotime( '-7 days' ) ) : ?>
						<span class="new-listing-tag">New Listing</span>
					<?php endif; ?>
				<?php endif; ?>
			</div>

			
			<div class="price-and-actions-wrapper">
					<span class="flexmls-price flexmls-title-large"><?php echo esc_html( $listing_display_price ); ?></span>
				<div class="actions-wrapper">
					<?php fmcAccount::write_carts( $record ); ?>
				</div>
			</div>
		</div>
	</div>
	<?php if ( $count_photos > 0 ) : ?>
		<?php
		// Build ordered gallery slides (photos + public videos/vtours injected after the first photo).
		$gallery_slides = array();
		$first_photo_large = '';
		$first_photo_thumb = '';
		foreach ( ( $sf['Photos'] ?? array() ) as $index => $p ) {
			if ( 0 === (int) $index ) {
				$first_photo_large = isset( $p['UriLarge'] ) ? $p['UriLarge'] : '';
				$first_photo_thumb = ! empty( $p['Uri300'] ) ? $p['Uri300'] : ( ! empty( $p['Uri640'] ) ? $p['Uri640'] : $first_photo_large );
			}
			if ( 1 === (int) $index ) {
				if ( $count_videos > 0 ) {
					foreach ( ( $sf['Videos'] ?? array() ) as $video ) {
						if ( isset( $video['Privacy'] ) && 'Public' === $video['Privacy'] ) {
							$gallery_slides[] = array(
								'type'  => 'video',
								'html'  => $this->iframe_from_html_or_url( $video['ObjectHtml'] ),
								'thumb' => $first_photo_thumb,
								'label' => __( 'Video', 'flexmls-idx' ),
							);
						}
					}
				}
				if ( $count_tours > 0 ) {
					foreach ( ( $sf['VirtualTours'] ?? array() ) as $vtour ) {
						if ( isset( $vtour['Privacy'] ) && 'Public' === $vtour['Privacy'] ) {
							$gallery_slides[] = array(
								'type'  => 'vtour',
								'uri'   => isset( $vtour['Uri'] ) ? $vtour['Uri'] : '',
								'bg'    => $first_photo_large,
								'thumb' => $first_photo_thumb,
								'label' => __( 'Virtual Tour', 'flexmls-idx' ),
							);
						}
					}
				}
			}
			$img_alt_attr = '';
			if ( ! empty( $p['Caption'] ) ) {
				$img_alt_attr = $p['Caption'];
			} elseif ( ! empty( $p['Name'] ) ) {
				$img_alt_attr = $p['Name'];
			} elseif ( ! empty( $one_line_address ) ) {
				$img_alt_attr = $one_line_address;
			} else {
				$img_alt_attr = 'Photo for listing #' . $sf['ListingId'];
			}
			$thumb_src = ! empty( $p['Uri300'] ) ? $p['Uri300'] : ( ! empty( $p['Uri640'] ) ? $p['Uri640'] : $p['UriLarge'] );
			$gallery_slides[] = array(
				'type'  => 'photo',
				'index' => (int) $index,
				'src'   => $p['UriLarge'],
				'thumb' => $thumb_src,
				'alt'   => $img_alt_attr,
				'label' => $img_alt_attr,
			);
		}
		$gallery_slide_count   = count( $gallery_slides );
		$use_mosaic_gallery    = ( 'mosaic' === $v2_listing_gallery_engine );
		$use_filmstrip_gallery = ( 'filmstrip' === $v2_listing_gallery_engine );
		$use_swiper_gallery    = ( 'swiper' === $v2_listing_gallery_engine );
		$mosaic_photos         = array();
		foreach ( $gallery_slides as $slide ) {
			if ( 'photo' === $slide['type'] ) {
				$mosaic_photos[] = $slide;
			}
		}
		$mosaic_preview_photos = array_slice( $mosaic_photos, 0, 5 );
		$mosaic_preview_count  = count( $mosaic_preview_photos );
		$mosaic_side_photos    = array_slice( $mosaic_preview_photos, 1 );
		$filmstrip_photos      = $mosaic_photos;
		$filmstrip_photo_count = count( $filmstrip_photos );
		?>
		<div class="slideshow-wrapper listing-section">
			<div class="flexmls-v2-slideshow-frame">
				<?php if ( $use_mosaic_gallery ) : ?>
					<?php
					$mosaic_main_index = 0;
					if ( ! empty( $mosaic_preview_photos[0] ) && isset( $mosaic_preview_photos[0]['index'] ) ) {
						$mosaic_main_index = (int) $mosaic_preview_photos[0]['index'];
					}
					$mosaic_nav_count = count( $mosaic_photos );
					?>
					<div
						id="listing-mosaic"
						class="flexmls-v2-mosaic flexmls-v2-mosaic--count-<?php echo (int) $mosaic_preview_count; ?>"
						data-active-list-index="0"
						data-active-photo-index="<?php echo esc_attr( $mosaic_main_index ); ?>"
						role="group"
						aria-label="<?php esc_attr_e( 'Listing photo preview', 'flexmls-idx' ); ?>"
					>
						<?php if ( ! empty( $mosaic_preview_photos[0] ) ) : ?>
							<?php $main_photo = $mosaic_preview_photos[0]; ?>
							<div class="flexmls-v2-mosaic-tile flexmls-v2-mosaic-main">
								<?php if ( $show_v2_photo_modal_button ) : ?>
									<button
										type="button"
										class="flexmls-v2-mosaic-main-hit photo_click"
										data-photo-index="<?php echo esc_attr( $main_photo['index'] ); ?>"
										aria-label="<?php echo esc_attr( sprintf( __( 'View photo %d', 'flexmls-idx' ), (int) $main_photo['index'] + 1 ) ); ?>"
									>
										<img
											class="flexmls-v2-mosaic-main-img"
											src="<?php echo esc_url( $main_photo['src'] ); ?>"
											data-src="<?php echo esc_url( $main_photo['src'] ); ?>"
											data-thumb="<?php echo esc_url( ! empty( $main_photo['thumb'] ) ? $main_photo['thumb'] : $main_photo['src'] ); ?>"
											data-photo-index="<?php echo esc_attr( $main_photo['index'] ); ?>"
											fetchpriority="high"
											decoding="async"
											alt="<?php echo esc_attr( $main_photo['alt'] ); ?>"
										/>
									</button>
								<?php else : ?>
									<img
										class="flexmls-v2-mosaic-main-img"
										src="<?php echo esc_url( $main_photo['src'] ); ?>"
										data-src="<?php echo esc_url( $main_photo['src'] ); ?>"
										data-thumb="<?php echo esc_url( ! empty( $main_photo['thumb'] ) ? $main_photo['thumb'] : $main_photo['src'] ); ?>"
										data-photo-index="<?php echo esc_attr( $main_photo['index'] ); ?>"
										fetchpriority="high"
										decoding="async"
										alt="<?php echo esc_attr( $main_photo['alt'] ); ?>"
									/>
								<?php endif; ?>
								<?php if ( $mosaic_nav_count > 1 ) : ?>
									<button type="button" class="flexmls-v2-mosaic-nav flexmls-v2-mosaic-prev" aria-label="<?php esc_attr_e( 'Previous photo', 'flexmls-idx' ); ?>">&lsaquo;</button>
									<button type="button" class="flexmls-v2-mosaic-nav flexmls-v2-mosaic-next" aria-label="<?php esc_attr_e( 'Next photo', 'flexmls-idx' ); ?>">&rsaquo;</button>
								<?php endif; ?>
								<div class="flexmls-v2-mosaic-toolbar">
									<span class="flexmls-v2-mosaic-counter" aria-live="polite">1 / <?php echo (int) $mosaic_nav_count; ?></span>
									<?php if ( $show_v2_photo_modal_button && $count_photos > 1 ) : ?>
										<button type="button" class="photo_click flexmls-v2-mosaic-view-all" data-photo-index="<?php echo esc_attr( $main_photo['index'] ); ?>">
											<svg class="flexmls-v2-mosaic-view-all-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
												<rect x="3" y="3" width="7" height="7" fill="none" stroke="currentColor" stroke-width="2" />
												<rect x="14" y="3" width="7" height="7" fill="none" stroke="currentColor" stroke-width="2" />
												<rect x="3" y="14" width="7" height="7" fill="none" stroke="currentColor" stroke-width="2" />
												<rect x="14" y="14" width="7" height="7" fill="none" stroke="currentColor" stroke-width="2" />
											</svg>
											<?php
											printf(
												/* translators: %d: number of listing photos */
												esc_html__( 'View all %d photos', 'flexmls-idx' ),
												(int) $count_photos
											);
											?>
										</button>
									<?php endif; ?>
								</div>
							</div>
						<?php endif; ?>
						<?php if ( ! empty( $mosaic_side_photos ) ) : ?>
							<div class="flexmls-v2-mosaic-side">
								<?php foreach ( $mosaic_side_photos as $side_i => $side_photo ) : ?>
									<button
										type="button"
										class="flexmls-v2-mosaic-tile flexmls-v2-mosaic-side-tile"
										data-list-index="<?php echo esc_attr( $side_i + 1 ); ?>"
										data-photo-index="<?php echo esc_attr( $side_photo['index'] ); ?>"
										data-src="<?php echo esc_url( $side_photo['src'] ); ?>"
										data-thumb="<?php echo esc_url( ! empty( $side_photo['thumb'] ) ? $side_photo['thumb'] : $side_photo['src'] ); ?>"
										data-alt="<?php echo esc_attr( $side_photo['alt'] ); ?>"
										aria-label="<?php echo esc_attr( sprintf( __( 'Show photo %d', 'flexmls-idx' ), (int) $side_photo['index'] + 1 ) ); ?>"
										aria-current="false"
									>
										<img src="<?php echo esc_url( ! empty( $side_photo['thumb'] ) ? $side_photo['thumb'] : $side_photo['src'] ); ?>" loading="lazy" decoding="async" alt="<?php echo esc_attr( $side_photo['alt'] ); ?>" />
									</button>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</div>
					<?php
					$mosaic_media_links = array();
					foreach ( $gallery_slides as $slide ) {
						if ( 'video' === $slide['type'] ) {
							$mosaic_media_links[] = array(
								'type'  => 'video',
								'label' => __( 'Video', 'flexmls-idx' ),
								'html'  => isset( $slide['html'] ) ? $slide['html'] : '',
							);
						} elseif ( 'vtour' === $slide['type'] ) {
							$mosaic_media_links[] = array(
								'type'  => 'vtour',
								'label' => __( 'Virtual Tour', 'flexmls-idx' ),
								'uri'   => isset( $slide['uri'] ) ? $slide['uri'] : '',
							);
						}
					}
					?>
					<?php if ( ! empty( $mosaic_media_links ) ) : ?>
						<div class="flexmls-v2-mosaic-media">
							<?php foreach ( $mosaic_media_links as $media_i => $media ) : ?>
								<?php if ( 'vtour' === $media['type'] && ! empty( $media['uri'] ) ) : ?>
									<a class="flexmls-v2-mosaic-media-link flexmls-btn flexmls-btn-sm flexmls-btn-primary flexmls-primary-color-background" href="<?php echo esc_url( $media['uri'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $media['label'] ); ?></a>
								<?php elseif ( 'video' === $media['type'] ) : ?>
									<details class="flexmls-v2-mosaic-media-video">
										<summary class="flexmls-btn flexmls-btn-sm"><?php echo esc_html( $media['label'] ); ?><?php echo ( $media_i > 0 ) ? ' ' . (int) ( $media_i + 1 ) : ''; ?></summary>
										<div class="flexmls-v2-mosaic-media-video-frame"><?php echo $media['html']; ?></div>
									</details>
								<?php endif; ?>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				<?php elseif ( $use_filmstrip_gallery && ! empty( $filmstrip_photos ) ) : ?>
					<?php $filmstrip_first = $filmstrip_photos[0]; ?>
					<div id="listing-filmstrip" class="flexmls-v2-filmstrip" data-active-index="0" role="group" aria-label="<?php esc_attr_e( 'Listing photo filmstrip', 'flexmls-idx' ); ?>">
						<div class="flexmls-v2-filmstrip-main">
							<?php if ( $show_v2_photo_modal_button ) : ?>
								<button
									type="button"
									class="flexmls-v2-filmstrip-main-hit photo_click"
									data-photo-index="<?php echo esc_attr( $filmstrip_first['index'] ); ?>"
									aria-label="<?php esc_attr_e( 'View larger photo', 'flexmls-idx' ); ?>"
								>
									<img
										class="flexmls-v2-filmstrip-main-img"
										src="<?php echo esc_url( $filmstrip_first['src'] ); ?>"
										data-photo-index="<?php echo esc_attr( $filmstrip_first['index'] ); ?>"
										fetchpriority="high"
										decoding="async"
										alt="<?php echo esc_attr( $filmstrip_first['alt'] ); ?>"
									/>
								</button>
							<?php else : ?>
								<img
									class="flexmls-v2-filmstrip-main-img"
									src="<?php echo esc_url( $filmstrip_first['src'] ); ?>"
									data-photo-index="<?php echo esc_attr( $filmstrip_first['index'] ); ?>"
									fetchpriority="high"
									decoding="async"
									alt="<?php echo esc_attr( $filmstrip_first['alt'] ); ?>"
								/>
							<?php endif; ?>
							<?php if ( $filmstrip_photo_count > 1 ) : ?>
								<button type="button" class="flexmls-v2-filmstrip-nav flexmls-v2-filmstrip-prev" aria-label="<?php esc_attr_e( 'Previous photo', 'flexmls-idx' ); ?>">&lsaquo;</button>
								<button type="button" class="flexmls-v2-filmstrip-nav flexmls-v2-filmstrip-next" aria-label="<?php esc_attr_e( 'Next photo', 'flexmls-idx' ); ?>">&rsaquo;</button>
							<?php endif; ?>
							<div class="flexmls-v2-filmstrip-toolbar">
								<span class="flexmls-v2-filmstrip-counter" aria-live="polite">1 / <?php echo (int) $filmstrip_photo_count; ?></span>
								<?php if ( $show_v2_photo_modal_button && $filmstrip_photo_count > 1 ) : ?>
									<button type="button" class="photo_click flexmls-v2-view-all-photos flexmls-btn flexmls-btn-sm" data-photo-index="<?php echo esc_attr( $filmstrip_first['index'] ); ?>">
										<?php
										printf(
											/* translators: %d: number of listing photos */
											esc_html__( 'View all %d photos', 'flexmls-idx' ),
											(int) $count_photos
										);
										?>
									</button>
								<?php endif; ?>
							</div>
						</div>
						<?php if ( $filmstrip_photo_count > 1 ) : ?>
							<div class="flexmls-v2-filmstrip-thumbs" role="list">
								<?php foreach ( $filmstrip_photos as $thumb_i => $thumb_photo ) : ?>
									<button
										type="button"
										class="flexmls-v2-filmstrip-thumb<?php echo ( 0 === $thumb_i ) ? ' is-active' : ''; ?>"
										role="listitem"
										data-filmstrip-index="<?php echo esc_attr( $thumb_i ); ?>"
										data-photo-index="<?php echo esc_attr( $thumb_photo['index'] ); ?>"
										data-src="<?php echo esc_url( $thumb_photo['src'] ); ?>"
										data-alt="<?php echo esc_attr( $thumb_photo['alt'] ); ?>"
										aria-label="<?php echo esc_attr( sprintf( __( 'Show photo %d', 'flexmls-idx' ), $thumb_i + 1 ) ); ?>"
										aria-current="<?php echo ( 0 === $thumb_i ) ? 'true' : 'false'; ?>"
									>
										<img src="<?php echo esc_url( ! empty( $thumb_photo['thumb'] ) ? $thumb_photo['thumb'] : $thumb_photo['src'] ); ?>" alt="" loading="lazy" decoding="async" />
									</button>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</div>
					<?php
					$filmstrip_media_links = array();
					foreach ( $gallery_slides as $slide ) {
						if ( 'video' === $slide['type'] ) {
							$filmstrip_media_links[] = array(
								'type'  => 'video',
								'label' => __( 'Video', 'flexmls-idx' ),
								'html'  => isset( $slide['html'] ) ? $slide['html'] : '',
							);
						} elseif ( 'vtour' === $slide['type'] ) {
							$filmstrip_media_links[] = array(
								'type'  => 'vtour',
								'label' => __( 'Virtual Tour', 'flexmls-idx' ),
								'uri'   => isset( $slide['uri'] ) ? $slide['uri'] : '',
							);
						}
					}
					?>
					<?php if ( ! empty( $filmstrip_media_links ) ) : ?>
						<div class="flexmls-v2-mosaic-media">
							<?php foreach ( $filmstrip_media_links as $media_i => $media ) : ?>
								<?php if ( 'vtour' === $media['type'] && ! empty( $media['uri'] ) ) : ?>
									<a class="flexmls-v2-mosaic-media-link flexmls-btn flexmls-btn-sm flexmls-btn-primary flexmls-primary-color-background" href="<?php echo esc_url( $media['uri'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $media['label'] ); ?></a>
								<?php elseif ( 'video' === $media['type'] ) : ?>
									<details class="flexmls-v2-mosaic-media-video">
										<summary class="flexmls-btn flexmls-btn-sm"><?php echo esc_html( $media['label'] ); ?><?php echo ( $media_i > 0 ) ? ' ' . (int) ( $media_i + 1 ) : ''; ?></summary>
										<div class="flexmls-v2-mosaic-media-video-frame"><?php echo $media['html']; ?></div>
									</details>
								<?php endif; ?>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				<?php else : ?>
					<?php if ( $show_v2_photo_modal_button ) : ?>
						<button type="button" class="photo_click flexmls-v2-photo-modal-trigger flexmls-btn flexmls-btn-sm flexmls-primary-color-font" aria-label="<?php esc_attr_e( 'View larger photo', 'flexmls-idx' ); ?>" title="<?php esc_attr_e( 'View larger photo', 'flexmls-idx' ); ?>">
							<svg class="flexmls-v2-photo-modal-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
								<polyline points="9,4 4,4 4,9" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="square" stroke-linejoin="miter" />
								<polyline points="15,4 20,4 20,9" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="square" stroke-linejoin="miter" />
								<polyline points="4,15 4,20 9,20" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="square" stroke-linejoin="miter" />
								<polyline points="20,15 20,20 15,20" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="square" stroke-linejoin="miter" />
							</svg>
						</button>
					<?php endif; ?>

					<?php if ( $use_swiper_gallery ) : ?>
						<div id="listing-slideshow" class="swiper flexmls-v2-swiper">
							<div class="swiper-wrapper">
								<?php foreach ( $gallery_slides as $slide_i => $slide ) : ?>
									<div class="swiper-slide<?php echo ( 'photo' !== $slide['type'] ) ? ' flexmls-v2-slide-' . esc_attr( $slide['type'] ) : ''; ?>">
										<?php if ( 'video' === $slide['type'] ) : ?>
											<div class="listing-image listing-video"><?php echo $slide['html']; ?></div>
										<?php elseif ( 'vtour' === $slide['type'] ) : ?>
											<div class="listing-image listing-vtour" style="background-image: url('<?php echo esc_url( $slide['bg'] ); ?>');">
												<div class="listing-vtour-card">
													<h3><?php esc_html_e( 'Virtual Tour', 'flexmls-idx' ); ?></h3>
													<a href="<?php echo esc_url( $slide['uri'] ); ?>" target="_blank" rel="noopener noreferrer">
														<div class="listing-vtour-card-link"><?php echo esc_html( $slide['uri'] ); ?></div>
														<button type="button" class="flexmls-btn flexmls-btn-primary flexmls-primary-color-background"><?php esc_html_e( 'View Tour', 'flexmls-idx' ); ?></button>
													</a>
												</div>
											</div>
										<?php else : ?>
											<?php if ( 0 === $slide_i ) : ?>
												<img src="<?php echo esc_url( $slide['src'] ); ?>" fetchpriority="high" decoding="async" data-photo-index="<?php echo esc_attr( $slide['index'] ); ?>" alt="<?php echo esc_attr( $slide['alt'] ); ?>" />
											<?php else : ?>
												<img class="swiper-lazy" data-src="<?php echo esc_url( $slide['src'] ); ?>" data-photo-index="<?php echo esc_attr( $slide['index'] ); ?>" alt="<?php echo esc_attr( $slide['alt'] ); ?>" />
												<div class="swiper-lazy-preloader"></div>
											<?php endif; ?>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
							</div>
							<div class="swiper-button-prev" aria-label="<?php esc_attr_e( 'Previous photo', 'flexmls-idx' ); ?>"></div>
							<div class="swiper-button-next" aria-label="<?php esc_attr_e( 'Next photo', 'flexmls-idx' ); ?>"></div>
							<div class="flexmls-v2-swiper-toolbar">
								<div class="flexmls-v2-swiper-counter" aria-live="polite"></div>
								<?php if ( $show_v2_photo_modal_button && $count_photos > 1 ) : ?>
									<button type="button" class="photo_click flexmls-v2-view-all-photos flexmls-btn flexmls-btn-sm">
										<?php
										printf(
											/* translators: %d: number of listing photos */
											esc_html__( 'View all %d photos', 'flexmls-idx' ),
											(int) $count_photos
										);
										?>
									</button>
								<?php endif; ?>
							</div>
						</div>
					<?php else : ?>
						<div id="listing-slideshow" class="owl-carousel">
							<?php foreach ( $gallery_slides as $slide_i => $slide ) : ?>
								<?php if ( 'video' === $slide['type'] ) : ?>
									<div class="listing-image listing-video"><?php echo $slide['html']; ?></div>
								<?php elseif ( 'vtour' === $slide['type'] ) : ?>
									<div class="listing-image listing-vtour" style="background-image: url('<?php echo esc_url( $slide['bg'] ); ?>');">
										<div class="listing-vtour-card">
											<h3><?php esc_html_e( 'Virtual Tour', 'flexmls-idx' ); ?></h3>
											<a href="<?php echo esc_url( $slide['uri'] ); ?>" target="_blank" rel="noopener noreferrer">
												<div class="listing-vtour-card-link"><?php echo esc_html( $slide['uri'] ); ?></div>
												<button type="button" class="flexmls-btn flexmls-btn-primary flexmls-primary-color-background"><?php esc_html_e( 'View Tour', 'flexmls-idx' ); ?></button>
											</a>
										</div>
									</div>
								<?php else : ?>
									<?php if ( 0 === $slide_i ) : ?>
										<img src="<?php echo esc_url( $slide['src'] ); ?>" fetchpriority="high" decoding="async" data-photo-index="<?php echo esc_attr( $slide['index'] ); ?>" alt="<?php echo esc_attr( $slide['alt'] ); ?>" />
									<?php else : ?>
										<img class="owl-lazy" data-src="<?php echo esc_url( $slide['src'] ); ?>" data-photo-index="<?php echo esc_attr( $slide['index'] ); ?>" alt="<?php echo esc_attr( $slide['alt'] ); ?>" />
									<?php endif; ?>
								<?php endif; ?>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				<?php endif; ?>
			</div>
			<div class="flexmls_connect__hidden">
				<?php foreach ( ( $sf['Photos'] ?? array() ) as $p ) : ?>
					<a href="<?php echo esc_url( $p['UriLarge'] ); ?>" data-connect-ajax="true" rel="p-<?php echo esc_attr( $sf['ListingKey'] ); ?>" title="<?php echo esc_attr( $p['Caption'] ); ?>"></a>
				<?php endforeach; ?>
			</div>
		</div>
		<?php if ( $use_mosaic_gallery ) : ?>
		<script type="text/javascript">
			jQuery( function () {
				var $root = jQuery( '#listing-mosaic' );
				if ( ! $root.length ) {
					return;
				}
				var $mainImg = $root.find( '.flexmls-v2-mosaic-main-img' ).first();
				var $mainHit = $root.find( '.flexmls-v2-mosaic-main-hit' );
				var $viewAll = $root.find( '.flexmls-v2-mosaic-view-all' );
				var $counter = $root.find( '.flexmls-v2-mosaic-counter' );
				var $side = $root.find( '.flexmls-v2-mosaic-side' );
				var $sideTiles = $root.find( '.flexmls-v2-mosaic-side-tile' );
				var photos = [];
				// Build from the existing hidden photo links to avoid fragile inline JSON.
				jQuery( '.slideshow-wrapper .flexmls_connect__hidden a' ).each( function ( i ) {
					var href = this.getAttribute( 'href' ) || '';
					if ( ! href ) {
						return;
					}
					photos.push( {
						index: i,
						src: href,
						thumb: href,
						alt: this.getAttribute( 'title' ) || ''
					} );
				} );
				// Prefer smaller thumbs from the initial side tiles when available.
				$sideTiles.each( function () {
					var photoIndex = parseInt( jQuery( this ).attr( 'data-photo-index' ), 10 );
					var thumb = jQuery( this ).attr( 'data-thumb' ) || jQuery( this ).find( 'img' ).attr( 'src' );
					if ( ! isNaN( photoIndex ) ) {
						if ( photos[ photoIndex ] ) {
							if ( thumb ) {
								photos[ photoIndex ].thumb = thumb;
							}
						}
					}
				} );
				if ( $mainImg.length ) {
					var mainIndex = parseInt( $mainImg.attr( 'data-photo-index' ), 10 );
					var mainThumb = $mainImg.attr( 'data-thumb' );
					if ( ! isNaN( mainIndex ) ) {
						if ( photos[ mainIndex ] ) {
							if ( mainThumb ) {
								photos[ mainIndex ].thumb = mainThumb;
							}
						}
					}
				}
				if ( ! $mainImg.length || ! photos.length ) {
					return;
				}
				var slotCount = Math.min( 4, Math.max( 0, photos.length - 1 ) );
				if ( slotCount > 0 ) {
					if ( ! $side.length ) {
						$side = jQuery( '<div class="flexmls-v2-mosaic-side"></div>' );
						$root.append( $side );
					}
					while ( $sideTiles.length < slotCount ) {
						$side.append(
							jQuery( '<button/>', {
								type: 'button',
								'class': 'flexmls-v2-mosaic-tile flexmls-v2-mosaic-side-tile',
								'aria-current': 'false'
							} ).append(
								jQuery( '<img/>', {
									src: '',
									alt: '',
									loading: 'lazy',
									decoding: 'async'
								} )
							)
						);
						$sideTiles = $side.find( '.flexmls-v2-mosaic-side-tile' );
					}
				}
				var getNeighborIndexes = function ( activeListIndex ) {
					var neighbors = [];
					var offset = 1;
					while ( neighbors.length < slotCount ) {
						if ( neighbors.length >= photos.length - 1 ) {
							break;
						}
						neighbors.push( ( activeListIndex + offset ) % photos.length );
						offset += 1;
					}
					return neighbors;
				};
				var updateSideGrid = function ( activeListIndex ) {
					if ( ! slotCount || ! $sideTiles.length ) {
						return;
					}
					var neighbors = getNeighborIndexes( activeListIndex );
					$sideTiles.each( function ( slot ) {
						var $tile = jQuery( this );
						if ( slot >= neighbors.length ) {
							$tile.hide().attr( 'aria-hidden', 'true' );
							return;
						}
						var photo = photos[ neighbors[ slot ] ];
						if ( ! photo ) {
							$tile.hide().attr( 'aria-hidden', 'true' );
							return;
						}
						$tile.show().attr( {
							'data-list-index': neighbors[ slot ],
							'data-photo-index': photo.index,
							'data-src': photo.src,
							'data-thumb': photo.thumb || photo.src,
							'data-alt': photo.alt || '',
							'aria-label': 'Show photo ' + ( ( parseInt( photo.index, 10 ) || 0 ) + 1 ),
							'aria-hidden': 'false',
							'aria-current': 'false'
						} ).removeClass( 'is-active' );
						$tile.find( 'img' ).attr( {
							src: photo.thumb || photo.src,
							alt: photo.alt || ''
						} );
					} );
				};
				var setActive = function ( listIndex ) {
					if ( listIndex < 0 ) {
						listIndex = photos.length - 1;
					}
					if ( listIndex >= photos.length ) {
						listIndex = 0;
					}
					var photo = photos[ listIndex ];
					if ( ! photo ) {
						return;
					}
					$mainImg.attr( {
						src: photo.src,
						alt: photo.alt || '',
						'data-src': photo.src,
						'data-thumb': photo.thumb || photo.src,
						'data-photo-index': photo.index
					} );
					if ( $mainHit.length ) {
						$mainHit.attr( 'data-photo-index', photo.index );
					}
					if ( $viewAll.length ) {
						$viewAll.attr( 'data-photo-index', photo.index );
					}
					$root.attr( {
						'data-active-list-index': listIndex,
						'data-active-photo-index': photo.index
					} );
					if ( $counter.length ) {
						$counter.text( ( listIndex + 1 ) + ' / ' + photos.length );
					}
					updateSideGrid( listIndex );
				};
				$root.on( 'click', '.flexmls-v2-mosaic-side-tile', function ( e ) {
					e.preventDefault();
					e.stopPropagation();
					var listIndex = parseInt( jQuery( this ).attr( 'data-list-index' ), 10 );
					if ( isNaN( listIndex ) || listIndex < 0 ) {
						return;
					}
					setActive( listIndex );
				} );
				$root.on( 'click', '.flexmls-v2-mosaic-prev', function ( e ) {
					e.preventDefault();
					e.stopPropagation();
					setActive( ( parseInt( $root.attr( 'data-active-list-index' ), 10 ) || 0 ) - 1 );
				} );
				$root.on( 'click', '.flexmls-v2-mosaic-next', function ( e ) {
					e.preventDefault();
					e.stopPropagation();
					setActive( ( parseInt( $root.attr( 'data-active-list-index' ), 10 ) || 0 ) + 1 );
				} );
				updateSideGrid( 0 );
			} );
		</script>
		<?php elseif ( $use_filmstrip_gallery ) : ?>
		<script type="text/javascript">
			jQuery( function () {
				var $root = jQuery( '#listing-filmstrip' );
				if ( ! $root.length ) {
					return;
				}
				var $thumbs = $root.find( '.flexmls-v2-filmstrip-thumb' );
				var $mainImg = $root.find( '.flexmls-v2-filmstrip-main-img' );
				var $mainHit = $root.find( '.flexmls-v2-filmstrip-main-hit' );
				var $viewAll = $root.find( '.flexmls-v2-view-all-photos' );
				var $counter = $root.find( '.flexmls-v2-filmstrip-counter' );
				var total = $thumbs.length;
				if ( ! total ) {
					return;
				}
				var setActive = function ( index ) {
					if ( index < 0 ) {
						index = total - 1;
					}
					if ( index >= total ) {
						index = 0;
					}
					var $thumb = $thumbs.eq( index );
					if ( ! $thumb.length ) {
						return;
					}
					var src = $thumb.attr( 'data-src' );
					var alt = $thumb.attr( 'data-alt' ) || '';
					var photoIndex = $thumb.attr( 'data-photo-index' );
					$thumbs.removeClass( 'is-active' ).attr( 'aria-current', 'false' );
					$thumb.addClass( 'is-active' ).attr( 'aria-current', 'true' );
					$mainImg.attr( {
						src: src,
						alt: alt,
						'data-photo-index': photoIndex
					} );
					if ( $mainHit.length ) {
						$mainHit.attr( 'data-photo-index', photoIndex );
					}
					if ( $viewAll.length ) {
						$viewAll.attr( 'data-photo-index', photoIndex );
					}
					$root.attr( 'data-active-index', index );
					$counter.text( ( index + 1 ) + ' / ' + total );
					if ( $thumb[0] ) {
						if ( $thumb[0].scrollIntoView ) {
							$thumb[0].scrollIntoView( { behavior: 'smooth', inline: 'center', block: 'nearest' } );
						}
					}
				};
				$root.on( 'click', '.flexmls-v2-filmstrip-thumb', function () {
					setActive( parseInt( jQuery( this ).attr( 'data-filmstrip-index' ), 10 ) || 0 );
				} );
				$root.on( 'click', '.flexmls-v2-filmstrip-prev', function ( e ) {
					e.preventDefault();
					e.stopPropagation();
					setActive( ( parseInt( $root.attr( 'data-active-index' ), 10 ) || 0 ) - 1 );
				} );
				$root.on( 'click', '.flexmls-v2-filmstrip-next', function ( e ) {
					e.preventDefault();
					e.stopPropagation();
					setActive( ( parseInt( $root.attr( 'data-active-index' ), 10 ) || 0 ) + 1 );
				} );
			} );
		</script>
		<?php elseif ( ! $use_mosaic_gallery ) : ?>
		<script type="text/javascript">
			jQuery( function () {
				var $slideshow = jQuery( '#listing-slideshow' );
				if ( ! $slideshow.length ) {
					return;
				}
				var notifyChanged = function () {
					$slideshow.trigger( 'flexmls:v2SlideshowChanged' );
					if ( window.flexmls_connect ) {
						if ( typeof flexmls_connect.updateV2PhotoModalTrigger === 'function' ) {
							flexmls_connect.updateV2PhotoModalTrigger( jQuery( '.flexmls-listing-details.flexmls-v2-widget' ).first() );
						}
					}
				};
				<?php if ( $use_swiper_gallery ) : ?>
				if ( typeof Swiper === 'undefined' ) {
					return;
				}
				var slideCount = <?php echo (int) $gallery_slide_count; ?>;
				var $counter = $slideshow.find( '.flexmls-v2-swiper-counter' );
				var updateCounter = function ( swiper ) {
					if ( ! $counter.length || ! swiper ) {
						return;
					}
					var current = ( typeof swiper.realIndex === 'number' ? swiper.realIndex : swiper.activeIndex ) + 1;
					$counter.text( current + ' / ' + slideCount );
				};
				var mainSwiper = new Swiper( '#listing-slideshow', {
					spaceBetween: 0,
					autoHeight: false,
					loop: slideCount > 1,
					watchOverflow: true,
					navigation: {
						nextEl: '#listing-slideshow .swiper-button-next',
						prevEl: '#listing-slideshow .swiper-button-prev'
					},
					lazy: {
						loadPrevNext: true,
						loadOnTransitionStart: true
					},
					on: {
						init: function () {
							updateCounter( this );
							notifyChanged();
						},
						slideChange: function () {
							updateCounter( this );
							notifyChanged();
						}
					}
				} );
				$slideshow.data( 'flexmlsSwiper', mainSwiper );
				<?php else : ?>
				$slideshow.owlCarousel( {
					lazyLoad: true,
					autoHeight: true,
					nav: true,
					dots: false,
					center: true,
					loop: true,
					navText: [ '\u2039', '\u203A' ],
					responsive: {
						0: { items: 1 },
						600: { items: 1 }
					},
					onInitialized: notifyChanged,
					onChanged: notifyChanged,
					onTranslated: notifyChanged
				} );
				<?php endif; ?>
			} );
		</script>
		<?php endif; ?>
	<?php endif; ?>

	<div class="main-details-section listing-section">
		<div class="flexmls-details">
			<?php
				$main_details = [
					['field' => 'PropertyTypeLabel', 'label' => 'Property Type'],
					['field' => 'BedsTotal', 'label' => 'Bedrooms'],
					['field' => 'BathsTotal', 'label' => 'Baths'],
				];

				if ( flexmlsConnect::is_not_blank_or_restricted( $sf['BuildingAreaTotal'] ?? '' ) ) {
					$main_details []= ['field' => 'BuildingAreaTotal', 'label' => 'Square Footage', 'value' => number_format( $sf['BuildingAreaTotal'] )]; 
				}

				elseif ( flexmlsConnect::is_not_blank_or_restricted( $sf['LivingArea'] ?? '' ) ) {
					$main_details []= ['field' => 'LivingArea', 'label' => 'Square Footage', 'value' => number_format( $sf['LivingArea'] )]; 
				}

				if ( flexmlsConnect::is_not_blank_or_restricted( $sf['LotSizeSquareFeet'] ?? '' ) ) {
					$main_details []= ['field' => 'LotSizeSquareFeet', 'label' => 'Lot Size (sq. ft.)', 'value' => number_format( $sf['LotSizeSquareFeet'] ) ];
				}

				if ( flexmlsConnect::is_not_blank_or_restricted( $sf['MlsStatus'] ?? '' ) ) {
					$main_details []= ['field' => 'MlsStatus', 'label' => 'Status' ];
				}

			?>

			<?php foreach ( $main_details as $detail ) : ?>
				<?php if ( flexmlsConnect::is_not_blank_or_restricted( $sf[ $detail['field'] ] ?? '' ) ) : ?>
					<?php $value = array_key_exists( 'value', $detail ) ? $detail['value'] : $sf[$detail['field']]; ?>
					<span class="flexmls-detail">
						<span class="detail-label flexmls-heading-font"><?php echo esc_html( $detail['label'] ); ?>:</span>
						<span class="detail-value"><?php echo esc_html( $value ); ?></span>
					</span>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
		<div class="price-and-dates">
			<?php if ( $listing_display_price !== '' ) : ?>
				<span class="flexmls-detail flexmls-price">
					<span class="detail-label">Current Price:</span>
					<span class="detail-value"><?php echo esc_html( $listing_display_price ); ?></span>
				</span>
			<?php endif; ?>
			<?php if( flexmlsConnect::is_not_blank_or_restricted( $sf['OnMarketDate'] ?? '' ) ) : ?>
				<span class="flexmls-detail">
					<span class="detail-label">List Date:</span>
					<span class="detail-value"><?php echo esc_html( date( 'n/d/Y', strtotime( $sf['OnMarketDate'] ) ) ); ?></span>
				</span>
			<?php endif; ?>
			<?php if( flexmlsConnect::is_not_blank_or_restricted( $sf['ListingUpdateTimestamp'] ?? '' ) ) : ?>
				<span class="flexmls-detail">
					<span class="detail-label">Last Modified:</span>
					<span class="detail-value"><?php echo esc_html( date( 'n/d/Y', strtotime( $sf['ListingUpdateTimestamp'] ) ) ); ?></span>
				</span>
			<?php endif; ?>
		</div>
	</div>
	  
	<div class="overview-section listing-section">
		<h2 class="flexmls-title-larger flexmls-primary-color-font flexmls-heading-font">Overview</h2>
		<?php if ( flexmlsConnect::is_not_blank_or_restricted( $sf['PublicRemarks'] ?? '' ) ) : ?>
			<h3 class="flexmls-title-large flexmls-heading-font overview-subhead">Description</h3>
			<?php
				$remarks_full = $sf['PublicRemarks'];
				$remarks_plain = wp_strip_all_tags( $remarks_full );
				$remarks_limit = 1000;
				$remarks_long = strlen( $remarks_plain ) > $remarks_limit;
				$remarks_teaser = $remarks_long ? substr( $remarks_plain, 0, $remarks_limit ) : '';
			?>
			<div class="flexmls-description">
				<span class="flexmls-description-teaser"><?php echo $remarks_long ? esc_html( $remarks_teaser ) : wp_kses_post( $remarks_full ); ?></span>
				<?php if ( $remarks_long ) : ?>
					<span class="flexmls-description-ellipsis">...</span>
					<a href="#" class="flexmls-description-read-more" aria-expanded="false">(Read more)</a>
					<span class="flexmls-description-full" style="display:none;"><?php echo wp_kses_post( $remarks_full ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( flexmlsConnect::is_not_blank_or_restricted( $sf['Supplement'] ?? '' ) ) : ?>
				<?php
					$supplement_full = $sf['Supplement'];
					$supplement_plain = wp_strip_all_tags( $supplement_full );
					$supplement_limit = 350;
					$is_long = strlen( $supplement_plain ) > $supplement_limit;
					$supplement_teaser = $is_long ? substr( $supplement_plain, 0, $supplement_limit ) : '';
				?>
				<div class="flexmls-supplement-wrapper">
					<p class="flexmls-supplement">
						<strong>Supplements:</strong>
						<span class="flexmls-supplement-teaser"><?php echo $is_long ? esc_html( $supplement_teaser ) : wp_kses_post( $supplement_full ); ?></span>
						<?php if ( $is_long ) : ?>
							<span class="flexmls-supplement-ellipsis">...</span>
							<a href="#" class="flexmls-supplement-read-more" aria-expanded="false">(Read more)</a>
							<span class="flexmls-supplement-full" style="display:none;"><?php echo wp_kses_post( $supplement_full ); ?></span>
						<?php endif; ?>
					</p>
				</div>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( isset( $sf['OpenHousesCount'] ) && $sf['OpenHousesCount'] > 0 && ! empty( $sf['OpenHouses'] ) ) : ?>
			<h3 class="flexmls-title-large flexmls-heading-font overview-subhead">Open Houses</h3>
			<ul class="open-houses-list-details">
				<?php foreach ( $sf['OpenHouses'] as $OpenHouse ) : ?>
					<?php
					$oh_date = isset( $OpenHouse['Date'] ) ? strtotime( $OpenHouse['Date'] ) : 0;
					$today_start = strtotime( date( 'Y-m-d' ) );
					$tomorrow_start = $today_start + 86400;
					if ( $oh_date >= $today_start && $oh_date < $tomorrow_start ) {
						$opening_day = 'Today';
					} elseif ( $oh_date >= $tomorrow_start && $oh_date < $tomorrow_start + 86400 ) {
						$opening_day = 'Tomorrow';
					} else {
						$opening_day = $oh_date ? date( 'l, F j', $oh_date ) : '';
					}
					$start_time = isset( $OpenHouse['StartTime'] ) ? $OpenHouse['StartTime'] : '';
					$end_time   = isset( $OpenHouse['EndTime'] ) ? $OpenHouse['EndTime'] : '';
					$time_part  = ( $start_time !== '' || $end_time !== '' ) ? ', ' . $start_time . ' - ' . $end_time : '';
					?>
					<li class="open-house-item"><?php echo esc_html( $opening_day . $time_part ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>

	<?php
			$fmc_detail_options = get_option( 'fmc_settings' );
			$expand_listing_detail_sections = isset( $fmc_detail_options['listing_detail_expand_sections'] ) ? (int) $fmc_detail_options['listing_detail_expand_sections'] : 0;
			$show_more_info_section = isset( $fmc_detail_options['listing_detail_show_more_info'] ) ? (int) $fmc_detail_options['listing_detail_show_more_info'] : 1;
	?>
	<div class="listing-section more-information-toggle">
		<h2 class="flexmls-title-larger flexmls-primary-color-font flexmls-heading-font">Listing Details <span class="mls-id">MLS# <?php echo esc_html( $sf['ListingId'] ); ?></span></h2>
	</div>

	<div class="features-section listing-section listing-more-information" data-expand-sections="<?php echo $expand_listing_detail_sections ? '1' : '0'; ?>">
		<div class="property-details">
			<?php
			// Labels already shown in hero/main-details/price-and-dates — do not repeat in Listing Details (SmartFrame-style)
			$detail_labels_suppress = array(
				'property type', 'propertytype', 'bedrooms', 'beds total', 'baths', 'baths total', 'square footage',
				'lot size (sq. ft.)', 'lot size (sq. ft)', 'lot size', 'status', 'mls status', 'current price',
				'list price', 'sold price', 'list date', 'on market date', 'last modified', 'listing date',
				'geo lat', 'geo lon', 'selling member', 'selling member name',
			);

			$normalize_section = function( $name ) {
				$n = trim( strtolower( (string) $name ) );
				if ( in_array( $n, array( 'location, tax & legal', 'location tax legal', 'location, legal & taxes', 'location legal taxes' ), true ) ) {
					return 'Location, Tax & Legal';
				}
				return $name;
			};

			// Parse a detail line "<b>Label:</b> value" or "Label: value" into [ 'label' => x, 'value' => y ]
			$parse_detail_line = function( $line ) {
				if ( preg_match( '/<b>\s*([^<]+)\s*:<\/b>\s*(.*)/s', trim( $line ), $m ) ) {
					return array( 'label' => trim( $m[1] ), 'value' => trim( $m[2] ) );
				}
				if ( preg_match( '/^([^:]+):\s*(.*)$/s', trim( strip_tags( $line ) ), $m ) ) {
					return array( 'label' => trim( $m[1] ), 'value' => trim( $m[2] ) );
				}
				return null;
			};

			$is_suppressed = function( $label ) use ( $detail_labels_suppress ) {
				$key = trim( strtolower( (string) $label ) );
				return in_array( $key, $detail_labels_suppress, true );
			};

			// Normalize boolean-like values (1/0, true/false) for display. Default: true/1 → "Yes", false/0 → "No".
			// Filter flexmls_listing_detail_display_value( $display_value, $raw_value, $label, $section_name ) allows per-field override (e.g. "Yes", "1", "True").
			$format_detail_value = function( $value, $label, $section_name ) {
				$raw = $value;
				if ( $value === true || $value === 1 || $value === '1' || $value === 'true' ) {
					$value = 'Yes';
				} elseif ( $value === false || $value === 0 || $value === '0' || $value === 'false' ) {
					$value = 'No';
				} else {
					$value = (string) $value;
				}
				return apply_filters( 'flexmls_listing_detail_display_value', $value, $raw, $label, $section_name );
			};

			// Build section => list of [ 'label' => x, 'value' => y ], deduped by label, suppressed labels excluded
			$all_property_details = array();

			// 1) Add from property_detail_values (MLS field order) first
			if ( ! empty( $this->property_detail_values ) && is_array( $this->property_detail_values ) ) {
				foreach ( $this->property_detail_values as $section_name => $section_fields ) {
					$norm = $normalize_section( $section_name );
					if ( ! isset( $all_property_details[ $norm ] ) ) {
						$all_property_details[ $norm ] = array();
					}
					$seen_labels = array();
					foreach ( $section_fields as $field_line ) {
						$parsed = $parse_detail_line( $field_line );
						if ( ! $parsed || $is_suppressed( $parsed['label'] ) ) {
							continue;
						}
						$resolved_label = $this->resolve_listing_detail_label( $parsed['label'] );
						if ( $resolved_label === null ) {
							continue;
						}
						$parsed['label'] = $resolved_label;
						$label_key = strtolower( $parsed['label'] );
						if ( isset( $seen_labels[ $label_key ] ) ) {
							continue;
						}
						$seen_labels[ $label_key ] = true;
						$parsed['value'] = $format_detail_value( $parsed['value'], $parsed['label'], $norm );
						$all_property_details[ $norm ][] = $parsed;
					}
				}
			}

			// 2) Add from custom_fields['Main'] only when label not already in section
			if ( isset( $custom_fields['Main'] ) && is_array( $custom_fields['Main'] ) ) {
				foreach ( $custom_fields['Main'] as $section_name => $section_fields ) {
					$norm = $normalize_section( $section_name );
					if ( ! isset( $all_property_details[ $norm ] ) ) {
						$all_property_details[ $norm ] = array();
					}
					$seen_labels = array();
					foreach ( $all_property_details[ $norm ] as $item ) {
						$seen_labels[ strtolower( $item['label'] ) ] = true;
					}
					foreach ( $section_fields as $field_name => $field_value ) {
						if ( ! $this->should_show_custom_field_fallback( $field_name ) ) {
							continue;
						}
						$display_label = $this->resolve_listing_custom_field_label( $field_name );
						if ( $is_suppressed( $display_label ) ) {
							continue;
						}
						$label_key = strtolower( trim( $display_label ) );
						if ( isset( $seen_labels[ $label_key ] ) ) {
							continue;
						}
						if ( is_array( $field_value ) ) {
							$display_vals = array();
							foreach ( $field_value as $val ) {
								if ( $val === true || $val === 1 ) {
									$display_vals[] = $format_detail_value( $val, $display_label, $norm );
								} elseif ( $val !== false && $val !== 0 ) {
									$display_vals[] = $format_detail_value( $val, $display_label, $norm );
								}
							}
							if ( ! empty( $display_vals ) ) {
								$seen_labels[ $label_key ] = true;
								$all_property_details[ $norm ][] = array( 'label' => $display_label, 'value' => implode( ', ', $display_vals ) );
							}
						} else {
							if ( $field_value !== false && $field_value !== 0 && $field_value !== '' ) {
								$seen_labels[ $label_key ] = true;
								$display_val = $format_detail_value( $field_value, $display_label, $norm );
								$all_property_details[ $norm ][] = array( 'label' => $display_label, 'value' => $display_val );
							}
						}
					}
				}
			}

			// Order sections: priority first (Address, Location Tax & Legal, General Property Info), then Property Features, then rest
			$priority_section_order = array( 'Address Information', 'Location, Tax & Legal', 'General Property Information' );
			$ordered_section_names = array();
			foreach ( $priority_section_order as $pname ) {
				if ( isset( $all_property_details[ $pname ] ) && ! empty( $all_property_details[ $pname ] ) ) {
					$ordered_section_names[] = $pname;
				}
			}
			foreach ( array_keys( $all_property_details ) as $k ) {
				if ( ! in_array( $k, $priority_section_order, true ) ) {
					$ordered_section_names[] = $k;
				}
			}
			// Build full display order with Property Features after General Property Information. Use placeholder for Property Features.
			$full_display_order = array();
			foreach ( $ordered_section_names as $name ) {
				$full_display_order[] = $name;
				if ( $name === 'General Property Information' && ! empty( $property_features_values ) ) {
					$full_display_order[] = '_PropertyFeatures_';
				}
			}
			if ( ! empty( $property_features_values ) && ! in_array( '_PropertyFeatures_', $full_display_order, true ) ) {
				$full_display_order[] = '_PropertyFeatures_';
			}
			// Remarks + misc sections often have long prose (Directions, Public Remarks). Wider breakpoints use a
			// 2-across grid for listing-detail-rows; stack those sections so each field gets full width.
			$section_uses_stacked_detail_rows = function( $name ) {
				$n = trim( (string) $name );
				$stacked = (bool) preg_match( '/remark/i', $n ) && (bool) preg_match( '/misc/i', $n );
				return (bool) apply_filters( 'flexmls_listing_detail_use_stacked_detail_rows', $stacked, $n );
			};
			// First 6 = standalone expandable sections; rest = sub-sections under "More Information" (SmartFrame-style)
			$first_six = array_slice( $full_display_order, 0, 6 );
			$more_info_items = array_slice( $full_display_order, 6 );

			// Output first 6 as standalone expandable sections
			if ( ! empty( $all_property_details ) || ! empty( $property_features_values ) ) : ?>
				<?php foreach ( $first_six as $section_name ) : ?>
					<?php
					if ( $section_name === '_PropertyFeatures_' ) {
						?>
				<div class="details-section flexmls-detail-section-toggle" data-initially-expanded="<?php echo $expand_listing_detail_sections ? '1' : '0'; ?>">
					<h3 class="detail-section-header flexmls-title-large flexmls-heading-font flexmls-primary-color-font flexmls-detail-section-header">Property Features</h3>
					<div class="flexmls-detail-section-body">
					<div class="property-details-wrapper property-features-rows">
						<?php foreach ( $property_features_values as $k => $v ) : ?>
							<?php $value_str = implode( '; ', array_filter( $v ) ); ?>
							<span class="detail-label flexmls-heading-font"><?php echo esc_html( $k ); ?>:</span>
							<span class="detail-value"><?php echo esc_html( $value_str ); ?></span>
						<?php endforeach; ?>
					</div>
					</div>
				</div>
						<?php
						continue;
					}
					$section_rows = isset( $all_property_details[ $section_name ] ) ? $all_property_details[ $section_name ] : array();
					if ( empty( $section_rows ) ) {
						continue;
					}
					?>
						<div class="details-section flexmls-detail-section-toggle" data-initially-expanded="<?php echo $expand_listing_detail_sections ? '1' : '0'; ?>">
							<h3 class="detail-section-header flexmls-title-large flexmls-heading-font flexmls-primary-color-font flexmls-detail-section-header"><?php echo esc_html( $section_name ); ?></h3>
							<div class="flexmls-detail-section-body">
							<?php
							$listing_detail_dl_class = 'property-details-wrapper listing-detail-rows';
							if ( $section_uses_stacked_detail_rows( $section_name ) ) {
								$listing_detail_dl_class .= ' listing-detail-rows--stacked';
							}
							?>
							<dl class="<?php echo esc_attr( $listing_detail_dl_class ); ?>">
								<?php foreach ( $section_rows as $row ) : ?>
									<dt class="detail-label flexmls-heading-font"><?php echo esc_html( $row['label'] ); ?></dt>
									<dd class="detail-value"><?php echo esc_html( $row['value'] ); ?></dd>
								<?php endforeach; ?>
							</dl>
							</div>
						</div>
				<?php endforeach; ?>

			<?php
			// "More Information" section: remaining sections as sub-sections (SmartFrame-style). Only output when Behavior setting allows.
			if ( $show_more_info_section && ! empty( $more_info_items ) ) :
				$more_info_expanded = $expand_listing_detail_sections ? '1' : '0';
			?>
				<div class="details-section details-section-more-info flexmls-detail-section-toggle" data-initially-expanded="<?php echo $more_info_expanded; ?>">
					<h3 class="detail-section-header flexmls-title-large flexmls-heading-font flexmls-primary-color-font flexmls-detail-section-header">More Information</h3>
					<div class="flexmls-detail-section-body">
						<?php foreach ( $more_info_items as $section_name ) : ?>
							<?php if ( $section_name === '_PropertyFeatures_' ) : ?>
								<div class="details-subsection">
									<h4 class="detail-subsection-header flexmls-heading-font flexmls-primary-color-font">Property Features</h4>
									<div class="property-details-wrapper property-features-rows">
										<?php foreach ( $property_features_values as $k => $v ) : ?>
											<?php $value_str = implode( '; ', array_filter( $v ) ); ?>
											<span class="detail-label flexmls-heading-font"><?php echo esc_html( $k ); ?>:</span>
											<span class="detail-value"><?php echo esc_html( $value_str ); ?></span>
										<?php endforeach; ?>
									</div>
								</div>
							<?php else :
								$section_rows = isset( $all_property_details[ $section_name ] ) ? $all_property_details[ $section_name ] : array();
								if ( empty( $section_rows ) ) {
									continue;
								}
							?>
								<div class="details-subsection">
									<h4 class="detail-subsection-header flexmls-heading-font flexmls-primary-color-font"><?php echo esc_html( $section_name ); ?></h4>
									<?php
									$listing_detail_dl_class = 'property-details-wrapper listing-detail-rows';
									if ( $section_uses_stacked_detail_rows( $section_name ) ) {
										$listing_detail_dl_class .= ' listing-detail-rows--stacked';
									}
									?>
									<dl class="<?php echo esc_attr( $listing_detail_dl_class ); ?>">
										<?php foreach ( $section_rows as $row ) : ?>
											<dt class="detail-label flexmls-heading-font"><?php echo esc_html( $row['label'] ); ?></dt>
											<dd class="detail-value"><?php echo esc_html( $row['value'] ); ?></dd>
										<?php endforeach; ?>
									</dl>
								</div>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
			<?php endif; ?>

			<?php $room_count = isset($room_values[0]) ? count($room_values[0]) : false; ?>
			<?php if ( $room_count ) : ?>
				<div class="details-section rooms-section flexmls-detail-section-toggle" data-initially-expanded="<?php echo $expand_listing_detail_sections ? '1' : '0'; ?>">
					<h3 class="detail-section-header flexmls-title-large flexmls-heading-font flexmls-primary-color-font flexmls-detail-section-header">Room Information</h3>
					<div class="flexmls-detail-section-body">
					<div class="flexmls-room-information-table-wrap">
						<table class="flexmls-room-information-table" width="100%">
							<thead>
								<tr>
									<?php foreach ( $room_names as $room_header ) : ?>
										<th scope="col"><?php echo esc_html( $room_header ); ?></th>
									<?php endforeach; ?>
								</tr>
							</thead>
							<tbody>
								<?php for ( $x = 0; $x < $room_count; $x++ ) : ?>
									<tr class="<?php echo ( 0 === $x % 2 ) ? 'flexmls-room-row-zebra' : ''; ?>">
										<?php for ( $i = 0; $i < count( $room_values ); $i++ ) : ?>
											<td><?php echo isset( $room_values[ $i ][ $x ] ) ? esc_html( $room_values[ $i ][ $x ] ) : ''; ?></td>
										<?php endfor; ?>
									</tr>
								<?php endfor; ?>
							</tbody>
						</table>
					</div>
					</div>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( ! empty( $sf['DocumentsCount'] ?? 0 ) ) : ?>
		<div class="documents-section listing-section">
			<h2 class="flexmls-title-larger flexmls-primary-color-font flexmls-heading-font">Documents</h2>
			<div class="flexmls-documents-wrapper">
				<?php $fmc_colorbox_extensions = [ 'gif', 'png' ]; ?>
				<?php foreach ( ( $sf['Documents'] ?? array() ) as $fmc_document ) : ?>
					<?php if ($fmc_document['Privacy']=='Public') : ?>
						<?php
							$fmc_extension = explode( '.', $fmc_document['Uri'] );
							$fmc_extension = ( $fmc_extension[ count( $fmc_extension ) - 1 ] );
							// Default opens via .fmc_document_pdf click handler (window.open).
							$fmc_file_image = $fmc_plugin_url . '/assets/images/docs_16.gif';
							$fmc_docs_class = "class='fmc_document fmc_document_pdf'";
							if ( $fmc_extension == 'pdf' ){
								$fmc_file_image = $fmc_plugin_url . '/assets/images/pdf-tiny.gif';
								$fmc_docs_class = "class='fmc_document fmc_document_pdf'";
							}
							elseif ( in_array( $fmc_extension, $fmc_colorbox_extensions ) ){
								$fmc_file_image = $fmc_plugin_url . '/assets/images/image_16.gif';
								$fmc_docs_class = "class='fmc_document fmc_document_colorbox'";
							}

							echo '<div><a ' . $fmc_docs_class . ' value="' . esc_url( $fmc_document['Uri'] ) . '"><img src="' . esc_url( $fmc_file_image ) . '" align="absmiddle" alt="View Document" title="View Document" /> ' . esc_html( $fmc_document['Name'] ) . ' &rsaquo;</a></div>';
						?>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endif; ?>

	<div class="map-section listing-section">
		<?php if ( isset ( $options['google_maps_api_key'] ) && $options['google_maps_api_key'] && flexmlsConnect::is_not_blank_or_restricted( $sf['Latitude'] ?? '' ) && flexmlsConnect::is_not_blank_or_restricted( $sf['Longitude'] ?? '' ) ) : ?>
			<?php
			$listing_map_height = '500px';
			if ( ! empty( $options['map_height'] ) ) {
				if ( strpos( $options['map_height'], 'px' ) !== false || strpos( $options['map_height'], '%' ) !== false ) {
					$listing_map_height = $options['map_height'];
				} else {
					$listing_map_height = intval( $options['map_height'] ) . 'px';
				}
			}
			?>
			<div class="flexmls-listing-map-wrapper">
				<div id="flexmls_connect__map_canvas" class="flex-map" data-fmc-map-lazy="1" style="height:<?php echo esc_attr( $listing_map_height ); ?>;" latitude="<?php echo esc_attr( $sf['Latitude'] ); ?>" longitude="<?php echo esc_attr( $sf['Longitude'] ); ?>"></div>
				<?php \FlexMLS\Admin\Enqueue::print_listing_detail_map_lazy_config_script( $options ); ?>
			</div>
		<?php endif; ?>
	</div>

	<div class="compliance-section listing-section">
		<?php fmcSearchResults::compliance_label( $record, "Detail" ); ?>

		<?php if ( flexmlsConnect::mls_requires_office_name_in_listing_details() ) : ?>
			<?php $listing_office_label = flexmlsConnect::listing_detail_list_office_label( $sf ); ?>
			<div class="flexmls-office-name">
				<span class="flexmls-bold-label"><?php echo esc_html( $listing_office_label ) ; ?></span>
				<?php echo esc_html( $sf['ListOfficeName'] ?? '' ); ?>
			</div>
		<?php endif; ?>

		<?php if ( flexmlsConnect::mls_requires_agent_name_in_listing_details() ) : ?>
			<div class="flexmls-agent-name-and-label-wrapper">
				<span class="flexmls-agent-name">
					<span class="flexmls-bold-label">Listing Agent: </span>
					<?php echo esc_html( $sf['ListAgentName'] ?? '' ); ?>

					<?php if ( flexmlsConnect::mls_requires_agent_phone_in_listing_details() ) : ?>
						<?php
						$phone_number = flexmlsConnect::get_agent_phone_with_fallback( $sf, 'detail' );
						if ( ! empty( $phone_number ) ) {
							echo "<br/>" . esc_html( $phone_number );
						}
						?>
					<?php endif; ?>

					<?php if ( flexmlsConnect::mls_requires_agent_email_in_listing_details() ) : ?>
						<?php
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- antispambot() emits HTML entities to deter email harvesters; esc_html() would double-encode and break it.
						echo " |  " . antispambot( sanitize_email( $sf['ListAgentEmail'] ?? '' ) );
						?>
					<?php endif; ?>

				</span>
			</div>
		<?php endif; ?>

		<?php foreach ( $compList as $reqs ) : ?>
			<?php if ( isset( $reqs[0], $reqs[1] ) && $reqs[0] === flexmlsConnect::LISTING_DETAIL_SELLING_OFFICE_LABEL && flexmlsConnect::is_not_blank_or_restricted( $reqs[1] ) ) : ?>
				<div class="flexmls-selling-office-name">
					<span class="flexmls-bold-label"><?php echo esc_html( flexmlsConnect::LISTING_DETAIL_SELLING_OFFICE_LABEL ); ?></span>
					<?php echo esc_html( $reqs[1] ); ?>
				</div>
			<?php endif; ?>
		<?php endforeach; ?>
	</div>

	<?php echo $this->render_source_mls_badge( $sf, 'source-mls-badge listing-section' ); ?>

	<div class="disclosure-section listing-section">
		<?php if ( ! flexmlsConnect::listing_detail_uses_ny_state_rules( $sf ) ) : ?>
			<?php foreach ( $compList as $reqs ) : ?>
				<?php if ( flexmlsConnect::is_not_blank_or_restricted( $reqs[1] ) ) : ?>
					<?php if ( $reqs[0] != 'Listing Office:' && $reqs[0] != 'Listing Courtesy of' && $reqs[0] != 'Listing Agent:' && $reqs[0] != flexmlsConnect::LISTING_DETAIL_SELLING_OFFICE_LABEL && $reqs[0] != 'LOGO' && ! ( flexmlsConnect::mls_requires_agent_name_in_listing_details() && ( $reqs[0] === 'Agent Phone:' || $reqs[0] === 'Agent Email:' ) ) ) : ?>
						<div class="listing-req"><?php echo esc_html( $reqs[0] ); ?> <?php
						if ( stripos( (string) $reqs[0], 'email' ) !== false ) {
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- antispambot() emits HTML entities to deter email harvesters; esc_html() would double-encode and break it.
							echo antispambot( sanitize_email( $reqs[1] ) );
						} else {
							echo esc_html( $reqs[1] );
						}
						?></div>
					<?php endif; ?>
				<?php endif; ?>
			<?php endforeach; ?>
		<?php endif; ?>
		
		<?php if ( array_key_exists( 'CompensationDisclaimer', $sf ) ) : ?>
		    <?php if ( flexmlsConnect::is_not_blank_or_restricted( $sf['CompensationDisclaimer'] ) ) : ?>
			<hr />
			<div class="compensation-disclaimer">
		    <?php echo wp_kses_post( $sf['CompensationDisclaimer'] ); ?>
			</div>
			<hr />
		    <?php endif; ?>
		<?php endif; ?>

		<?php if( flexmlsConnect::NAR_broker_attribution( $sf ) ) : ?>
		<div class='listing-req'>Broker Attribution: 
			<?php echo esc_html( flexmlsConnect::NAR_broker_attribution( $sf ) ); ?>
		</div>
		<hr />
		<?php endif; ?>

		<div class="disclosure-text">
			<?php echo wp_kses_post( flexmlsConnect::get_big_idx_disclosure_text() ); ?>
		</div>
		<hr />
		
		<div class="fbs-branding" style="text-align: center;">
          <?php echo flexmlsConnect::fbs_products_branding_link(); ?>
      </div>
	</div>
</div>
<script>
(function() {
	var listingDetails = document.querySelector('.flexmls-listing-details.flexmls-v2-widget');
	if (!listingDetails) return;
	// Contact-agent CTA: read the (server-side escaped) args from the data attribute and open the contact form.
	listingDetails.querySelectorAll('[data-flexmls-contact]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			if (typeof flexmls_connect === 'undefined' || typeof flexmls_connect.contactForm !== 'function') {
				return;
			}
			try {
				flexmls_connect.contactForm(JSON.parse(btn.getAttribute('data-flexmls-contact')));
			} catch (e) {}
		});
	});
	function bindExpandableText(linkSelector, containerSelector, teaserSel, ellipsisSel, fullSel) {
		listingDetails.querySelectorAll(linkSelector).forEach(function(link) {
			link.addEventListener('click', function(e) {
				e.preventDefault();
				var wrapper = this.closest(containerSelector);
				if (!wrapper) return;
				var teaser = wrapper.querySelector(teaserSel);
				var ellipsis = wrapper.querySelector(ellipsisSel);
				var full = wrapper.querySelector(fullSel);
				var expanded = this.getAttribute('aria-expanded') === 'true';
				if (expanded) {
					if (teaser) teaser.style.display = '';
					if (ellipsis) ellipsis.style.display = '';
					if (full) full.style.display = 'none';
					this.textContent = '(Read more)';
					this.setAttribute('aria-expanded', 'false');
				} else {
					if (teaser) teaser.style.display = 'none';
					if (ellipsis) ellipsis.style.display = 'none';
					if (full) full.style.display = '';
					this.textContent = '(Read less)';
					this.setAttribute('aria-expanded', 'true');
				}
			});
		});
	}
	bindExpandableText('.flexmls-description-read-more', '.flexmls-description', '.flexmls-description-teaser', '.flexmls-description-ellipsis', '.flexmls-description-full');
	bindExpandableText('.flexmls-supplement-read-more', '.flexmls-supplement', '.flexmls-supplement-teaser', '.flexmls-supplement-ellipsis', '.flexmls-supplement-full');
	// Collapsible listing detail sections
	var expandByDefault = false;
	var featuresSection = listingDetails.querySelector('.features-section');
	if ( featuresSection ) {
		expandByDefault = featuresSection.getAttribute('data-expand-sections') === '1';
	}
	listingDetails.querySelectorAll('.flexmls-detail-section-toggle').forEach(function(section) {
		var initiallyExpanded = section.getAttribute('data-initially-expanded') === '1';
		var header = section.querySelector('.flexmls-detail-section-header');
		var body = section.querySelector('.flexmls-detail-section-body');
		if (!header || !body) return;
		if (!initiallyExpanded) {
			section.classList.add('flexmls-detail-section-collapsed');
			body.style.display = 'none';
		}
		header.setAttribute('tabIndex', '0');
		header.setAttribute('role', 'button');
		header.setAttribute('aria-expanded', initiallyExpanded ? 'true' : 'false');
		header.addEventListener('click', function() {
			var collapsed = section.classList.contains('flexmls-detail-section-collapsed');
			section.classList.toggle('flexmls-detail-section-collapsed', !collapsed);
			body.style.display = collapsed ? '' : 'none';
			header.setAttribute('aria-expanded', collapsed ? 'true' : 'false');
		});
		header.addEventListener('keydown', function(e) {
			if (e.key === 'Enter' || e.key === ' ') {
				e.preventDefault();
				header.click();
			}
		});
	});
})();
</script>
