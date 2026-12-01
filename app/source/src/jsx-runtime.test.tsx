import { describe, it, expect, vi } from 'vitest';
import { Children, isValidElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { Fragment, jsx, jsxDEV, jsxs } from './jsx-runtime';

describe('jsx runtime over React.createElement', () => {
  it('should build an element React 18 accepts, carrying type and props', () => {
    const element = jsx('button', { className: 'save', children: 'Save' });

    expect(isValidElement(element)).toBe(true);
    expect(element.type).toBe('button');
    expect(element.props).toEqual({ className: 'save', children: 'Save' });
  });

  it('should pass the key through to the element', () => {
    const element = jsx('li', { children: 'a' }, 'row-1');

    expect(element.key).toBe('row-1');
  });

  it('should leave the key null when none is given', () => {
    expect(jsx('li', {}).key).toBeNull();
  });

  it('should keep several static children in order', () => {
    const element = jsxs('ul', {
      children: [jsx('li', { children: 'a' }), jsx('li', { children: 'b' })],
    });

    expect(Children.count(element.props.children)).toBe(2);
    expect(renderToStaticMarkup(element)).toBe('<ul><li>a</li><li>b</li></ul>');
  });

  it('should render a fragment without a wrapper element', () => {
    const element = jsx(Fragment, { children: [jsx('b', { children: 'x' }, 'x'), 'y'] });

    expect(renderToStaticMarkup(element)).toBe('<b>x</b>y');
  });

  it('should render a function component with its props', () => {
    const Greeting = ({ name }: { name: string }) => jsx('p', { children: `Hi ${name}` });

    expect(renderToStaticMarkup(jsx(Greeting, { name: 'Ada' }))).toBe('<p>Hi Ada</p>');
  });

  it('should treat the development entry like jsx or jsxs by isStatic', () => {
    const children = [
      jsxDEV('i', { children: '1' }, '1', false),
      jsxDEV('i', { children: '2' }, '2', false),
    ];
    const element = jsxDEV('div', { children }, undefined, true);

    expect(renderToStaticMarkup(element)).toBe('<div><i>1</i><i>2</i></div>');
  });

  it('should still warn about a dynamic child list without keys', () => {
    const error = vi.spyOn(console, 'error').mockImplementation(() => undefined);
    const list = [jsx('li', { children: 'a' }), jsx('li', { children: 'b' })];

    jsx('ul', { children: list });

    expect(String(error.mock.calls[0]?.[0])).toContain('unique "key"');
    error.mockRestore();
  });
});
