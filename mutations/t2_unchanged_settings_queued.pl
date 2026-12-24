# field_controller::save(): every save of an existing field queues the rewrite.
s~if \(\$previous !== self::value_settings\(\$this->get_config\(\)\)\) \{~if (true) {~s;
