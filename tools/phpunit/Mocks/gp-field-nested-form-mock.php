<?php

// phpcs:disable PSR1.Classes.ClassDeclaration.MissingNamespace

if ( ! class_exists( 'GP_Field_Nested_Form' ) ) {
	class GP_Field_Nested_Form extends \GF_Field {
		public $type = 'form';
	}
}

if ( ! class_exists( 'GPNF_Entry' ) ) {
	class GPNF_Entry {
		public static $editable = [];

		public static function can_current_user_edit_entry( $entry ) {
			return in_array( (int) $entry['id'], self::$editable, true );
		}
	}
}
