import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { Batch, BatchOutput, Ration } from '../../core/models';

type Payload = Record<string, unknown>;

/**
 * Appels de l'API pour les lots, leurs rations et leurs sorties.
 * Les lectures passent par httpResource dans les pages ; ce service ne porte
 * que les écritures.
 */
@Injectable({ providedIn: 'root' })
export class BatchesApi {
  private readonly http = inject(HttpClient);

  create(data: Payload): Observable<{ data: Batch }> {
    return this.http.post<{ data: Batch }>('/api/batches', data);
  }

  update(id: number, data: Payload): Observable<{ data: Batch }> {
    return this.http.patch<{ data: Batch }>(`/api/batches/${id}`, data);
  }

  /** Cycle de vie : démarrer, clôturer, annuler. */
  transition(
    id: number,
    action: 'start' | 'complete' | 'cancel',
    data: Payload = {},
  ): Observable<{ data: Batch }> {
    return this.http.post<{ data: Batch }>(`/api/batches/${id}/${action}`, data);
  }

  delete(id: number): Observable<void> {
    return this.http.delete<void>(`/api/batches/${id}`);
  }

  addRation(batchId: number, data: Payload): Observable<{ data: Ration }> {
    return this.http.post<{ data: Ration }>(`/api/batches/${batchId}/rations`, data);
  }

  updateRation(id: number, data: Payload): Observable<{ data: Ration }> {
    return this.http.patch<{ data: Ration }>(`/api/rations/${id}`, data);
  }

  deleteRation(id: number): Observable<void> {
    return this.http.delete<void>(`/api/rations/${id}`);
  }

  recordOutput(batchId: number, data: Payload): Observable<{ data: BatchOutput }> {
    return this.http.post<{ data: BatchOutput }>(`/api/batches/${batchId}/outputs`, data);
  }

  cancelOutput(id: number): Observable<void> {
    return this.http.delete<void>(`/api/outputs/${id}`);
  }
}
