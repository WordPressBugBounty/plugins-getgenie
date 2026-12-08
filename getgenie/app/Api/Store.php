<?php

namespace GenieAi\App\Api;

class Store
{

    public $prefix  = '';
    public $param   = '';
    public $request = null;

    public function __construct()
    {
        add_action('rest_api_init', function () {
            register_rest_route('getgenie/v1/store', '(?P<post_id>[\d]+)/(?P<key>[\w-]+)', array(
                'methods'             => \WP_REST_Server::ALLMETHODS,
                'callback'            => [$this, 'action'],
                'permission_callback' => [$this, 'permission_check'],
            ));
        });
    }

    public function permission_check($request)
    {
        if (!wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
            return new \WP_Error('getgenie_nonce_mismatch', 'Nonce mismatch.', ['status' => 403]);
        }

        if (!is_user_logged_in() || !current_user_can('edit_post', (int) $request['post_id'])) {
            return new \WP_Error('getgenie_access_denied', 'Access denied.', ['status' => rest_authorization_required_code()]);
        }

        return true;
    }

    public function action($request)
    {
        $post_id = (int) $request['post_id'];
        $key     = $request['key'];
        $prefix  = GETGENIE_BLOGWIZARD_PREFIX;

        if (!in_array($key, getgenie_blogwizard_store_objects(), true)) {
            return [
                "status"  => "fail",
                "message" => [
                    "Invalid key",
                ],
            ];
        }

        // Decode before sanitizing. Sanitizing the raw JSON text misses markup
        // written with JSON escapes such as <, which json_decode turns back into "<".
        $body = $request->get_body();
        $data = json_decode($body);

        if (trim($body) !== '' && json_last_error() !== JSON_ERROR_NONE) {
            return [
                "status"  => "fail",
                "message" => [
                    "Invalid data",
                ],
            ];
        }

        if ($key === 'serpData') {
            $serpData = json_decode(get_post_meta($post_id, $prefix . $key, true));

            if (!empty($serpData) && !empty($serpData->competitorData) && !empty($data->competitorData)) {

                array_push($serpData->competitorData, $data->competitorData[0]);
                $data->competitorData = $serpData->competitorData;
            }

            $serpData = (object) array_merge((array) $serpData, (array) $data);

            if (isset($data->competitorData) && empty($data->competitorData)) {
                $serpData->competitorData = "";
            }

            $data = $serpData;
        }

        // Sanitize every decoded string (and object key), then re-encode for storage.
        $data = wp_json_encode($this->sanitize_value($data));

        update_post_meta($post_id, $prefix . $key, wp_slash($data));

        return [
            "status"  => "success",
            "data" => get_post_meta($post_id, $prefix . $key, true),
            "message" => [
                "Successfully stored",
            ],
        ];
    }

    /**
     * Recursively runs wp_kses_post() on every string in decoded JSON data.
     * Numbers, booleans and null are returned unchanged.
     */
    private function sanitize_value($value)
    {
        if (is_string($value)) {
            return wp_kses_post($value);
        }

        if (is_array($value)) {
            return array_map([$this, 'sanitize_value'], $value);
        }

        if (is_object($value)) {
            $clean = new \stdClass();

            foreach (get_object_vars($value) as $prop => $item) {
                $clean->{wp_kses_post((string) $prop)} = $this->sanitize_value($item);
            }

            return $clean;
        }

        return $value;
    }
}
