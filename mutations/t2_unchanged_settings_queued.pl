# field_controller::save(): every save of an existing field queues the rewrite.
s~if \(self::value_settings\(is_array\(\$before\) \? \$before : \[\]\) !== self::value_settings\(\$this->get_config\(\)\)\) \{~if (true) {~s;
