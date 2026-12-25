<?php

declare(strict_types=1);

namespace Modules\IAM\Livewire;

use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Jeffgreco13\FilamentBreezy\Livewire\MyProfileComponent;

/** @property-read Schema $form */
class CustomSessionComponent extends MyProfileComponent
{
    public static $sort = 20;

    public array $data;

    public $user;

    protected string $view = 'iam::livewire.custom-session-component';

    public static function getSessions(): array
    {
        if (config(key: 'session.driver') !== 'database') {
            return [];
        }

        return collect(value: DB::connection(config(key: 'session.connection'))
            ->table(table: config(key: 'session.table', default: 'sessions'))
            ->where(column: 'user_id', operator: auth()->user()
                ->getAuthIdentifier())
            ->latest(column: 'last_activity')
            ->get())
            ->map(callback: function ($session): object {
                $agent = self::deviceDetails((string) $session->user_agent);

                return (object) [
                    'device' => [
                        'browser' => $agent['browser'],
                        'desktop' => $agent['desktop'],
                        'mobile' => $agent['mobile'],
                        'tablet' => $agent['tablet'],
                        'platform' => $agent['platform'],
                    ],
                    'ip_address' => $session->ip_address,
                    'is_current_device' => $session->id === request()->session()->getId(),
                    'last_active' => Carbon::createFromTimestamp($session->last_activity)->diffForHumans(),
                ];
            })->toArray();
    }

    public static function logoutOtherBrowserSessions($password): void
    {
        if (! Hash::check($password, auth()->user()->password)) {
            Notification::make()
                ->danger()
                ->title(__('notifications.delete.error.title'))
                ->send();

            return;
        }
        auth()->guard()->logoutOtherDevices($password);
        request()->session()
            ->put(['password_hash_' . auth()->getDefaultDriver() => auth()->user()->getAuthPassword()]);
        self::deleteOtherSessionRecords();
    }

    public function mount()
    {
        $this->user = Filament::getCurrentOrDefaultPanel()
            ->auth()
            ->user();
        // This component has no persisted user attribute: the form contains
        // only session controls and action inputs. Never read a nonexistent
        // `custom_session_component` attribute from portal identities.
        $this->form->fill([]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            ViewField::make('browserSessions')
                ->hiddenLabel()
                ->view('filament-infrastructure::filament.components.forms.browser-sessions')
                ->viewData(['data' => self::getSessions()]),
            Actions::make([
                Action::make('delete')
                    ->label(__('actions.delete'))
                    ->requiresConfirmation()
                    ->modalHeading(__('actions.delete_modal.heading'))
                    ->modalDescription(__('actions.delete_modal.description'))
                    ->modalSubmitActionLabel(__('actions.delete_modal.confirm'))
                    ->schema([
                        TextInput::make('password')
                            ->label(__('labels.password'))
                            ->password()
                            ->revealable()
                            ->required(),
                    ])
                    ->action(function (array $data) {
                        self::logoutOtherBrowserSessions($data['password']);
                    }),
            ]),
        ])
            ->statePath('data');
    }

    /** @return array{browser:string,desktop:bool,mobile:bool,tablet:bool,platform:string} */
    protected static function deviceDetails(string $userAgent): array
    {
        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'OPR/') => 'Opera',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'Unknown',
        };
        $tablet = (bool) preg_match('/ipad|tablet/i', $userAgent);
        $mobile = ! $tablet && (bool) preg_match('/mobile|android|iphone|ipod/i', $userAgent);
        $platform = match (true) {
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Mac OS') => 'macOS',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'iPhone'), str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'Unknown',
        };

        return [
            'browser' => $browser,
            'desktop' => ! $mobile && ! $tablet,
            'mobile' => $mobile,
            'tablet' => $tablet,
            'platform' => $platform,
        ];
    }

    protected static function deleteOtherSessionRecords()
    {
        if (config('session.driver') !== 'database') {
            return;
        }
        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', auth()->user()->getAuthIdentifier())
            ->where('id', '!=', request()->session()->getId())
            ->delete();
    }
}
