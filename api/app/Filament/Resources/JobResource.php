<?php

namespace App\Filament\Resources;

use App\Actions\Jobs\AssignRider;
use App\Actions\Payments\ProcessRefund;
use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use App\Enums\RiderStatus;
use App\Models\Job;
use App\Models\Rider;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;
use BackedEnum;

class JobResource extends Resource
{
    protected static ?string $model = Job::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-truck';

    protected static string | UnitEnum | null $navigationGroup = 'Operations';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')->bold()->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (JobStatus $state): string => match ($state) {
                        JobStatus::AWAITING_PAYMENT => 'gray',
                        JobStatus::PAID => 'info',
                        JobStatus::RIDER_ASSIGNED => 'primary',
                        JobStatus::AT_DEPOT, JobStatus::PICKED_UP, JobStatus::IN_TRANSIT, JobStatus::ARRIVED => 'warning',
                        JobStatus::DELIVERED, JobStatus::COMPLETED => 'success',
                        JobStatus::FAILED_PICKUP, JobStatus::FAILED_DELIVERY, JobStatus::DISPUTED, JobStatus::CANCELLED, JobStatus::REFUNDED => 'danger',
                    }),
                TextColumn::make('customer.name')->label('Customer')->searchable(),
                TextColumn::make('rider.name')->label('Assigned Rider')->placeholder('Unassigned'),
                TextColumn::make('depot.name')->label('Depot'),
                TextColumn::make('total_kobo')
                    ->label('Total')
                    ->formatStateUsing(fn (int $state): string => '₦' . number_format($state / 100, 2)),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->actions([
                Action::make('assign_rider')
                    ->label('Assign Rider')
                    ->icon('heroicon-o-user-plus')
                    ->color('primary')
                    ->visible(fn (Job $record) => $record->status === JobStatus::PAID)
                    ->form([
                        Select::make('rider_id')
                            ->label('Select Approved Rider')
                            ->options(fn () => Rider::query()
                                ->where('status', RiderStatus::APPROVED)
                                ->with('user')
                                ->get()
                                ->pluck('user.name', 'id')
                            )
                            ->required()
                            ->searchable(),
                    ])
                    ->action(function (Job $record, array $data, AssignRider $action) {
                        $rider = Rider::findOrFail($data['rider_id']);
                        $action->execute($record, $rider, auth()->user());

                        Notification::make()
                            ->title('Rider Assigned')
                            ->success()
                            ->send();
                    }),
                Action::make('issue_refund')
                    ->label('Issue Refund')
                    ->icon('heroicon-o-arrow-path')
                    ->color('danger')
                    ->visible(fn (Job $record) => $record->status->canTransitionTo(JobStatus::REFUNDED) && $record->payments()->where('status', PaymentStatus::SUCCESS)->exists())
                    ->requiresConfirmation()
                    ->form([
                        TextInput::make('reason')
                            ->label('Refund Reason')
                            ->placeholder('e.g. Failed pickup / Package damaged / Cancelled order')
                            ->required(),
                    ])
                    ->action(function (Job $record, array $data, ProcessRefund $action) {
                        $action->execute($record, auth()->user(), $data['reason']);

                        Notification::make()
                            ->title('Refund Processed')
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => \App\Filament\Resources\JobResource\Pages\ListJobs::route('/'),
        ];
    }
}

