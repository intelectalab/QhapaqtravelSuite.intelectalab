<?php

declare(strict_types=1);

define('ABSPATH', __DIR__.'/');
define('KIPUCONTROL_VERSION', '1.0.0');

final class WP_Error
{
    public function __construct(private string $code = '', private string $message = '', private mixed $data = null) {}

    public function get_error_code(): string
    {
        return $this->code;
    }

    public function get_error_message(): string
    {
        return $this->message;
    }

    public function get_error_data(): mixed
    {
        return $this->data;
    }
}

final class WP_REST_Response
{
    public array $headers = [];

    public function __construct(public mixed $data = null, public int $status = 200) {}

    public function header(string $name, string $value): void
    {
        $this->headers[$name] = $value;
    }
}

final class WpStub
{
    public static array $options = [];

    public static array $requests = [];

    public static array $responses = [];

    public static string $home = 'https://blog.andeshorizonte.pe';

    public static function reset(): void
    {
        self::$options = [];
        self::$requests = [];
        self::$responses = [];
    }
}

function __($text, $domain = null)
{
    return $text;
}

function esc_html__($text, $domain = null)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function esc_html($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function esc_attr($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function esc_url($url)
{
    return preg_match('#^https?://#i', (string) $url) === 1 ? htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8') : '';
}

function wp_strip_all_tags($text)
{
    return strip_tags((string) $text);
}

function wp_parse_url($url, $component = -1)
{
    return parse_url((string) $url, $component);
}

function wp_json_encode($data)
{
    return json_encode($data);
}

function get_option($name, $default = false)
{
    return WpStub::$options[$name] ?? $default;
}

function update_option($name, $value, $autoload = null)
{
    WpStub::$options[$name] = $value;

    return true;
}

function delete_option($name)
{
    unset(WpStub::$options[$name]);

    return true;
}

function home_url($path = '')
{
    return WpStub::$home.$path;
}

function untrailingslashit($value)
{
    return rtrim((string) $value, '/\\');
}

function is_wp_error($thing)
{
    return $thing instanceof WP_Error;
}

function wp_remote_post($url, $args = [])
{
    WpStub::$requests[] = ['url' => $url, 'args' => $args];
    $response = array_shift(WpStub::$responses);

    return $response ?? new WP_Error('http_request_failed', 'sin respuesta');
}

function wp_remote_retrieve_response_code($response)
{
    return $response['response']['code'] ?? 0;
}

function wp_remote_retrieve_body($response)
{
    return $response['body'] ?? '';
}
