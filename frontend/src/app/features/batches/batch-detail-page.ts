import { DatePipe, DecimalPipe } from '@angular/common';
import { HttpErrorResponse, httpResource } from '@angular/common/http';
import { Component, computed, inject, input, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDatepickerModule } from '@angular/material/datepicker';
import { MatDialog } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { MatTableModule } from '@angular/material/table';
import { MatTabsModule } from '@angular/material/tabs';
import { MatTooltipModule } from '@angular/material/tooltip';
import { RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth-service';
import { Batch, BatchOutput, BatchPerformance, Input, Paginated, Ration } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { OptionsService } from '../../core/options-service';
import { AriaryPipe } from '../../shared/ariary-pipe';
import { confirmAction } from '../../shared/confirm-dialog';
import { applyServerErrors, errorMessage, toApiDate } from '../../shared/forms';
import { BatchesApi } from './batches-api';

@Component({
  selector: 'app-batch-detail-page',
  imports: [
    AriaryPipe,
    DatePipe,
    DecimalPipe,
    ReactiveFormsModule,
    RouterLink,
    MatButtonModule,
    MatCardModule,
    MatDatepickerModule,
    MatFormFieldModule,
    MatIconModule,
    MatInputModule,
    MatProgressBarModule,
    MatSelectModule,
    MatTableModule,
    MatTabsModule,
    MatTooltipModule,
  ],
  templateUrl: './batch-detail-page.html',
  styleUrl: './batch-detail-page.scss',
})
export class BatchDetailPage {
  /** Identifiant du lot, lu dans l'URL /batches/:id. */
  readonly id = input.required<string>();

  protected readonly auth = inject(AuthService);
  protected readonly options = inject(OptionsService);
  private readonly api = inject(BatchesApi);
  private readonly dialog = inject(MatDialog);
  private readonly notifier = inject(Notifier);
  private readonly fb = inject(FormBuilder);

  protected readonly batchResource = httpResource<{ data: Batch }>(
    () => `/api/batches/${this.id()}`,
  );
  protected readonly batch = computed(() => this.batchResource.value()?.data);

  private readonly rationsResource = httpResource<{ data: Ration[] }>(
    () => `/api/batches/${this.id()}/rations`,
  );
  protected readonly rations = computed(() => this.rationsResource.value()?.data ?? []);

  private readonly outputsResource = httpResource<{ data: BatchOutput[] }>(
    () => `/api/batches/${this.id()}/outputs`,
  );
  protected readonly outputs = computed(() => this.outputsResource.value()?.data ?? []);

  // Résultats économiques : réservés au responsable (pas de requête sinon).
  private readonly performanceResource = httpResource<{ data: BatchPerformance }>(() =>
    this.auth.isManager() ? `/api/batches/${this.id()}/performance` : undefined,
  );
  protected readonly performance = computed(() => this.performanceResource.value()?.data);

  private readonly feedsResource = httpResource<Paginated<Input>>(() =>
    this.auth.isManager()
      ? { url: '/api/inputs', params: { category: 'feed', active: 1, per_page: 100 } }
      : undefined,
  );
  protected readonly feeds = computed(() => this.feedsResource.value()?.data ?? []);

  /** Un technicien n'enregistre que des mortalités ; ventes et réformes : responsable. */
  protected readonly outputTypes = computed(() =>
    this.options
      .list('batch_output_types')
      .filter((t) => this.auth.isManager() || t.value === 'mortality'),
  );

  protected readonly isActive = computed(() => this.batch()?.status.value === 'active');

  /** Avancement d'un lot en cours : jours écoulés sur la durée prévue. */
  protected readonly progress = computed(() => {
    const batch = this.batch();

    if (!batch || batch.status.value !== 'active') {
      return null;
    }

    const day = 86_400_000;
    const start = new Date(`${batch.started_on}T00:00:00`).getTime();
    const end = new Date(`${batch.expected_end_on}T00:00:00`).getTime();
    const planned = Math.max(1, Math.round((end - start) / day));
    const elapsed = Math.max(0, Math.round((Date.now() - start) / day));

    return { elapsed, planned, percent: Math.min(100, Math.round((elapsed / planned) * 100)) };
  });
  protected readonly rationColumns = ['input', 'kg', 'period', 'need', 'actions'];
  protected readonly outputColumns = [
    'date',
    'type',
    'heads',
    'weight',
    'amount',
    'notes',
    'user',
    'actions',
  ];
  protected readonly errorMessage = errorMessage;
  protected readonly saving = signal(false);

  protected readonly rationForm = this.fb.group({
    input_id: [null as number | null, Validators.required],
    kg_per_head_per_day: [
      null as number | null,
      [Validators.required, Validators.min(0.001), Validators.max(10)],
    ],
    starts_on: [new Date() as Date | null, Validators.required],
  });

  protected readonly outputForm = this.fb.group({
    type: ['mortality', Validators.required],
    head_count: [1 as number | null, [Validators.required, Validators.min(1)]],
    occurred_on: [new Date() as Date | null, Validators.required],
    total_weight_kg: [null as number | null],
    sale_amount: [null as number | null],
    notes: [''],
  });

  protected refresh(): void {
    this.batchResource.reload();
    this.rationsResource.reload();
    this.outputsResource.reload();
    this.performanceResource.reload();
  }

  /** Démarrer, clôturer ou annuler le lot, après confirmation. */
  protected transition(action: 'start' | 'complete' | 'cancel'): void {
    const batch = this.batch()!;
    const texts = {
      start: {
        title: 'Démarrer le lot',
        message: `Les animaux du lot ${batch.code} sont arrivés ?`,
        confirm: 'Démarrer',
      },
      complete: {
        title: 'Clôturer le lot',
        message: `Le lot ${batch.code} sera clôturé aujourd'hui. Toutes les sorties d'animaux doivent être enregistrées.`,
        confirm: 'Clôturer',
      },
      cancel: {
        title: 'Annuler le lot',
        message: `Le lot ${batch.code} ne démarrera jamais.`,
        confirm: 'Annuler le lot',
        danger: true,
      },
    }[action];

    confirmAction(this.dialog, texts).subscribe((ok) => {
      if (ok) {
        this.api.transition(batch.id, action).subscribe(() => {
          this.notifier.success(`Lot ${batch.code} : ${texts.confirm.toLowerCase()} — fait.`);
          this.refresh();
        });
      }
    });
  }

  protected addRation(): void {
    if (this.rationForm.invalid) {
      this.rationForm.markAllAsTouched();
      return;
    }
    const value = this.rationForm.getRawValue();

    this.api
      .addRation(this.batch()!.id, { ...value, starts_on: toApiDate(value.starts_on) })
      .subscribe({
        next: () => {
          this.notifier.success('Ration ajoutée.');
          this.rationForm.reset({
            input_id: null,
            kg_per_head_per_day: null,
            starts_on: new Date(),
          });
          this.rationsResource.reload();
        },
        error: (e: HttpErrorResponse) =>
          applyServerErrors(this.rationForm, e).forEach((m) => this.notifier.error(m)),
      });
  }

  /** Fin d'une ration aujourd'hui (changement de stade, par exemple). */
  protected endRation(ration: Ration): void {
    this.api.updateRation(ration.id, { ends_on: toApiDate(new Date()) }).subscribe(() => {
      this.notifier.success('Ration terminée.');
      this.rationsResource.reload();
    });
  }

  protected deleteRation(ration: Ration): void {
    confirmAction(this.dialog, {
      title: 'Supprimer la ration',
      message: `Supprimer la ration de ${ration.input.name} ?`,
      confirm: 'Supprimer',
      danger: true,
    }).subscribe(
      (ok) => ok && this.api.deleteRation(ration.id).subscribe(() => this.rationsResource.reload()),
    );
  }

  protected recordOutput(): void {
    if (this.outputForm.invalid) {
      this.outputForm.markAllAsTouched();
      return;
    }
    const value = this.outputForm.getRawValue();
    const isSale = value.type === 'sale';
    this.saving.set(true);

    this.api
      .recordOutput(this.batch()!.id, {
        type: value.type,
        head_count: value.head_count,
        occurred_on: toApiDate(value.occurred_on),
        total_weight_kg: value.total_weight_kg,
        notes: value.notes || null,
        // Le montant ne concerne que les ventes (sinon l'API refuse le champ).
        ...(isSale ? { sale_amount: value.sale_amount } : {}),
      })
      .subscribe({
        next: () => {
          this.saving.set(false);
          this.notifier.success('Sortie enregistrée.');
          this.outputForm.reset({
            type: value.type,
            head_count: 1,
            occurred_on: new Date(),
            notes: '',
          });
          this.refresh();
        },
        error: (e: HttpErrorResponse) => {
          this.saving.set(false);
          applyServerErrors(this.outputForm, e).forEach((m) => this.notifier.error(m));
        },
      });
  }

  protected cancelOutput(output: BatchOutput): void {
    confirmAction(this.dialog, {
      title: 'Annuler la saisie',
      message: `L'effectif sera restauré (${output.head_count} animal(aux))${output.revenue ? ' et la recette supprimée' : ''}.`,
      confirm: 'Annuler la saisie',
      danger: true,
    }).subscribe((ok) => ok && this.api.cancelOutput(output.id).subscribe(() => this.refresh()));
  }
}
