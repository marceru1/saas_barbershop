<?php

namespace App\Filament\Pages;

use App\Enums\AgendamentoStatus;
use App\Models\Agendamento;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Página "Agenda de Hoje" — Filament v5.
 *
 * Caminho escolhido: página própria com tabela embutida, no mesmo padrão que
 * a v5 usa para listagens fora de Resource (vendor/filament/filament/src/
 * Resources/Pages/ListRecords.php): implements HasTable + InteractsWithTable
 * e `content(Schema)` com `EmbeddedTable::make()`. A tabela é read-only
 * (sem ações), paginação 10/20, atualiza sozinha a cada 30s.
 */
class AgendaHoje extends Page implements HasTable
{
    use InteractsWithTable;

    // Ícone removido: o grupo "Operação" já tem ícone no AdminPanelProvider e
    // o Filament v5 não aceita ícone no grupo E nos itens ao mesmo tempo.
    protected static string | BackedEnum | null $navigationIcon = null;

    protected static ?string $slug = 'agenda-hoje';

    protected static ?string $navigationLabel = 'Agenda de Hoje';

    protected static ?string $title = 'Agenda de Hoje';

    protected static string | UnitEnum | null $navigationGroup = 'Operação';

    // Dashboard tem navigationSort -2; -1 garante "logo após o Dashboard".
    protected static ?int $navigationSort = -1;

    public function getHeading(): string | Htmlable
    {
        return 'Agenda de Hoje · ' . today()->format('d/m/Y');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Agendamento::query()
                ->hoje()
                ->with(['cliente', 'barbeiro', 'servicos']))
            ->defaultSort('horario_inicio', 'asc')
            ->columns([
                TextColumn::make('horario_inicio')
                    ->label('Horário')
                    ->sortable()
                    ->state(fn (Agendamento $record): string => sprintf(
                        '%s – %s',
                        $record->horario_inicio->format('H:i'),
                        $record->horario_fim->format('H:i'),
                    )),

                TextColumn::make('cliente.nome')
                    ->label('Cliente')
                    ->searchable()
                    ->placeholder('Não informado'),

                TextColumn::make('barbeiro.nome')
                    ->label('Barbeiro')
                    ->searchable()
                    ->placeholder('Qualquer barbeiro'),

                TextColumn::make('servicos.nome')
                    ->label('Serviços')
                    ->badge()
                    ->placeholder('Nenhum serviço anexado'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (AgendamentoStatus $state): string => $state->label())
                    ->color(fn (AgendamentoStatus $state): string => match ($state) {
                        AgendamentoStatus::Pendente => 'warning',
                        AgendamentoStatus::Confirmado => 'info',
                        AgendamentoStatus::EmAndamento => 'primary',
                        AgendamentoStatus::Concluido => 'success',
                        AgendamentoStatus::Cancelado, AgendamentoStatus::NoShow => 'danger',
                    }),
            ])
            ->paginated([10, 20])
            ->poll('30s')
            ->striped()
            ->emptyStateHeading('Nenhum agendamento para hoje')
            ->emptyStateDescription('Os novos agendamentos de hoje aparecem aqui automaticamente.')
            ->emptyStateIcon('heroicon-o-calendar-days');
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                EmbeddedTable::make(),
            ]);
    }
}
