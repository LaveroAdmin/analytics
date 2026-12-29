<?php

namespace LaveroAdmin\Admin\Analytics\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Audit log entry for analytics API synchronization runs.
 */
class AnalyticsSyncLog extends Model
{
    /**
     * Mass-assignable attributes.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'provider',
        'trigger',
        'date_from',
        'date_to',
        'status',
        'rows_synced',
        'duration_ms',
        'message',
        'details',
        'started_at',
        'finished_at',
    ];

    /**
     * Attribute type casts.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'date_from'   => 'date:Y-m-d',
        'date_to'     => 'date:Y-m-d',
        'rows_synced' => 'integer',
        'duration_ms' => 'integer',
        'details'     => 'array',
        'started_at'  => 'datetime',
        'finished_at' => 'datetime',
    ];

    /**
     * Initialize connection and table name from LaveroAdmin config.
     *
     * @param array<string, mixed> $attributes Initial model attributes.
     */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        $this->setTable(config('admin.extensions.analytics.sync_logs_table', 'analytics_sync_logs'));
    }

    /**
     * Redact sensitive tokens, secrets, and private keys before persisting log messages.
     *
     * @param string $text Raw message or exception text.
     *
     * @return string
     */
    public static function redactSecrets(string $text): string
    {
        if ($text === '') {
            return '';
        }

        $redacted = preg_replace('/(Authorization\s*:\s*)(OAuth|Bearer)\s+[^\s"\']+/i', '$1$2 [REDACTED]', $text) ?? $text;
        $redacted = preg_replace('/\b(OAuth|Bearer)\s+[A-Za-z0-9\-_.~+\/=]{10,}/i', '$1 [REDACTED]', $redacted) ?? $redacted;
        $redacted = preg_replace('/-----BEGIN [A-Z ]*PRIVATE KEY-----[\s\S]*?-----END [A-Z ]*PRIVATE KEY-----/i', '[REDACTED PRIVATE KEY]', $redacted) ?? $redacted;
        $redacted = preg_replace('/("(?:private_key|client_secret|refresh_token|access_token|oauth_token|token|secret|password|api_key)"\s*:\s*")[^"]*"/i', '$1[REDACTED]"', $redacted) ?? $redacted;
        $redacted = preg_replace('/((?:access_token|refresh_token|client_secret|oauth_token|api_key|token|secret)=)[^&\s"\']+/i', '$1[REDACTED]', $redacted) ?? $redacted;

        return mb_substr($redacted, 0, 2000);
    }
}
