import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';
import { PigMood } from './pig-mood';

/**
 * Cochon animé de la page de connexion.
 *
 * Le dessin est un SVG unique : chaque partie (oreilles, yeux, bouche,
 * pattes, cœurs, larme) est un groupe nommé. L'humeur devient une classe
 * de l'hôte (`mood-hiding`, `mood-sad`…) et le SCSS décide, pour chaque
 * classe, quelles parties sont visibles, où sont les pattes et quelles
 * animations tournent. Toutes les animations sont en CSS : aucune
 * bibliothèque, et le système "réduire les animations" est respecté.
 */
@Component({
  selector: 'app-pig-mascot',
  templateUrl: './pig-mascot.html',
  styleUrl: './pig-mascot.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: {
    // Décoratif : le message d'erreur ou la redirection portent l'information.
    'aria-hidden': 'true',
    '[class]': "'mood-' + mood()",
    '[style.--gaze]': 'effectiveGaze()',
  },
})
export class PigMascot {
  readonly mood = input<PigMood>('idle');

  /** Regard horizontal (−1 à +1), suivi seulement quand le cochon regarde l'e-mail. */
  readonly gaze = input(0);

  protected readonly effectiveGaze = computed(() => (this.mood() === 'watching' ? this.gaze() : 0));
}
