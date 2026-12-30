<?php

class flexmlsConnectPageLogout {

	function pre_tasks( $tag ){
		// Delete the server-side session record and expire the cookie. (WP-1445)
		\flexmlsConnectPortalUser::clear_session();
		wp_redirect( home_url() );
		exit;
	}

	function generate_page(){
		return null;
	}

}