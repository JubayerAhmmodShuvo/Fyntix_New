import { renderToString } from 'react-dom/server';
import { Navigation } from '../../src/chrome';
import { Definitions } from '../../src/chrome';
export function render(path: string, intro: boolean) {
  return renderToString(<Navigation path={path} dark={false} intro={intro} navigate={() => {}} />);
}
export function defs() { return renderToString(<Definitions />); }
export { backgroundFor } from '../../src/motion';
