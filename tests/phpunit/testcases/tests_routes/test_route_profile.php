<?php

class GP_Test_Route_Profile extends GP_UnitTestCase_Route {
	public $route_class = 'GP_Route_Profile';

	private function create_user_and_set_as_current( $user_login ) {
		$user = $this->factory->user->create( array( 'user_login' => $user_login ) );
		wp_set_current_user( $user );
		return $user;
	}

	private function load_profile_view( $user ) {
		$this->route->loaded_template = null;

		$this->do_route_request(
			function () use ( $user ) {
				$this->route->profile_view( $user );
			}
		);

		return $this->route->loaded_template;
	}

	private function load_profile_get() {
		$this->route->loaded_template = null;

		$this->do_route_request(
			function () {
				$this->route->profile_get();
			}
		);

		return $this->route->loaded_template;
	}

	public function test_profile_view() {
		$this->set_normal_user_as_current();

		$this->assertSame( 'profile-public', $this->load_profile_view( '' ) );

		$this->assertSame( '404', $this->load_profile_view( '0' ) );
		$this->assertSame( '404', $this->load_profile_view( ' ' ) );
		$this->assertSame( '404', $this->load_profile_view( 'fake_user' ) );

		$this->create_user_and_set_as_current( 'test_user' );
		$this->assertSame( 'profile-public', $this->load_profile_view( 'test_user' ) );
	}

	public function test_profile_get() {
		$this->set_normal_user_as_current();
		$this->assertSame( 'profile', $this->load_profile_get() );

		// Test that the profile page is not shown to a logged out user.
		wp_set_current_user( 0 );
		$this->assertNull( $this->load_profile_get() );
	}

}
