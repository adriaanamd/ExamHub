import { CartesianGrid, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { CalibratedItemSummary, CalibrationModel } from '@/entities/psychometric';
import { buildItemCurve } from './lib/item-curves';

export function IrtItemCurves({ item, model }: { item: CalibratedItemSummary; model: CalibrationModel }) {
  const data = buildItemCurve(item, model);
  if (data.length === 0) {
    return <p className="rounded-lg bg-gray-50 p-3 text-sm text-gray-600">This item has no finite parameter estimate to plot.</p>;
  }

  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <figure aria-label={`Item characteristic curve for ${item.itemId}`} className="rounded-xl border border-gray-200 bg-white p-3">
        <figcaption className="mb-2 text-sm font-semibold text-gray-800">Item characteristic curve</figcaption>
        <div role="img" aria-label={`Probability of a correct answer by ability for item ${item.itemId}`}>
          <ResponsiveContainer width="100%" height={220}>
            <LineChart data={data} margin={{ top: 8, right: 12, bottom: 2, left: 0 }}>
              <CartesianGrid strokeDasharray="3 3" />
              <XAxis dataKey="ability" type="number" domain={[-4, 4]} tickCount={5} label={{ value: 'Construct ability', position: 'insideBottom', offset: -2 }} />
              <YAxis domain={[0, 1]} tickCount={5} />
              <Tooltip formatter={value => Number(value).toFixed(3)} labelFormatter={value => `Ability ${Number(value).toFixed(2)}`} />
              <Line type="monotone" dataKey="probability" name="Correct response probability" stroke="#4f46e5" dot={false} isAnimationActive={false} />
            </LineChart>
          </ResponsiveContainer>
        </div>
      </figure>
      <figure aria-label={`Item information curve for ${item.itemId}`} className="rounded-xl border border-gray-200 bg-white p-3">
        <figcaption className="mb-2 text-sm font-semibold text-gray-800">Item information curve</figcaption>
        <div role="img" aria-label={`Fisher information by ability for item ${item.itemId}`}>
          <ResponsiveContainer width="100%" height={220}>
            <LineChart data={data} margin={{ top: 8, right: 12, bottom: 2, left: 0 }}>
              <CartesianGrid strokeDasharray="3 3" />
              <XAxis dataKey="ability" type="number" domain={[-4, 4]} tickCount={5} label={{ value: 'Construct ability', position: 'insideBottom', offset: -2 }} />
              <YAxis domain={[0, 'auto']} />
              <Tooltip formatter={value => Number(value).toFixed(3)} labelFormatter={value => `Ability ${Number(value).toFixed(2)}`} />
              <Line type="monotone" dataKey="information" name="Fisher information" stroke="#0f766e" dot={false} isAnimationActive={false} />
            </LineChart>
          </ResponsiveContainer>
        </div>
      </figure>
    </div>
  );
}
