import type { CalibratedItemSummary, CalibrationModel } from '@/entities/psychometric';

export interface ItemCurvePoint {
  ability: number;
  probability: number;
  information: number;
}

export function buildItemCurve(item: CalibratedItemSummary, model: CalibrationModel): ItemCurvePoint[] {
  const difficulty = item.difficulty;
  const discrimination = model === 'rasch' ? 1 : item.discrimination;
  const guessing = model === '3pl' ? item.guessing : 0;
  if (difficulty === null || discrimination === null || guessing === null
    || !Number.isFinite(difficulty) || !Number.isFinite(discrimination) || !Number.isFinite(guessing)
    || discrimination <= 0 || guessing < 0 || guessing >= 1) {
    return [];
  }

  return Array.from({ length: 33 }, (_, index) => {
    const ability = -4 + index * 0.25;
    const logistic = 1 / (1 + Math.exp(-discrimination * (ability - difficulty)));
    const probability = guessing + (1 - guessing) * logistic;
    const derivative = (1 - guessing) * discrimination * logistic * (1 - logistic);
    const denominator = probability * (1 - probability);
    return {
      ability,
      probability,
      information: denominator > 1e-12 ? (derivative * derivative) / denominator : 0,
    };
  });
}
