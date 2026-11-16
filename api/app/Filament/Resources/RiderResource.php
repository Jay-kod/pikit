<?php

namespace App\Filament\Resources;

use App\Actions\Riders\ApproveRider;
use App\Enums\RiderStatus;
use App\Models\Rider;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;
use BackedEnum;

class RiderResource extends Resource
{
    protected static ?string $model = Rider::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-identification';

    protected static string | UnitEnum | null $navigationGroup = 'Operations';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('user.name')->label('Name')->searchable(),
                TextColumn::make('user.email')->label('Email')->searchable(),
                TextColumn::make('user.phone')->label('Phone'),
                TextColumn::make('vehicle_type')->badge(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (RiderStatus $state): string => match ($state) {
                        RiderStatus::APPROVED => 'success',
                        RiderStatus::PENDING => 'warning',
                        RiderStatus::SUSPENDED => 'danger',
                    }),
                IconColumn::make('is_available')
                    ->boolean()
                    ->label('Available'),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->actions([
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Rider $record) => $record->status === RiderStatus::PENDING)
                    ->action(function (Rider $record, ApproveRider $action) {
                        $action->execute($record, auth()->user());
                        Notification::make()
                            ->title('Rider Approved')
                            ->success()
                            ->send();
                    }),
                Action::make('suspend')
                    ->label('Suspend')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Rider $record) => $record->status === RiderStatus::APPROVED)
                    ->action(function (Rider $record) {
                        $record->status = RiderStatus::SUSPENDED;
                        $record->is_available = false;
                        $record->save();
                        Notification::make()
                            ->title('Rider Suspended')
                            ->warning()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => \App\Filament\Resources\RiderResource\Pages\ListRiders::route('/'),
        ];
    }
}

