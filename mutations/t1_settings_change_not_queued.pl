# field_controller::save(): a change of settings never queues the rewrite.
s~if \(\$previous !== self::value_settings\(\$this->get_config\(\)\)\) \{~if (false) {~s;
