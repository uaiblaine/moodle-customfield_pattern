# field_controller::save(): a change of settings never queues the rewrite.
s~if \(self::value_settings\(is_array\(\$before\) \? \$before : \[\]\) !== self::value_settings\(\$this->get_config\(\)\)\) \{~if (false) {~s;
