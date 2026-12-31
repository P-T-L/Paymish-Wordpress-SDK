<?php
// Tests only: talk to the stand-in API instead of Paymish.
add_filter( 'paymish_wc_api_url', static fn() => 'http://api:8080' );
