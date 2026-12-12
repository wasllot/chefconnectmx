import { describe, expect, it } from 'vitest';
import { hasVariables, renderTemplate } from './templates';

describe('plantillas SEO (mismas reglas que la API)', () => {
  const vars = {
    title: 'Sayulita',
    zone: 'Sayulita',
    sitename: 'ChefConnectMX',
    ally_name: 'Mariana Ortega',
    ally_type: 'chef',
  };

  it('sustituye variables y el separador', () => {
    expect(renderTemplate('Chefs privados en %%zone%% %%sep%% %%sitename%%', vars, '·')).toBe(
      'Chefs privados en Sayulita · ChefConnectMX',
    );
    expect(renderTemplate('%%title%% %%sep%% %%sitename%%', vars, '|')).toBe(
      'Sayulita | ChefConnectMX',
    );
  });

  it('omite variables desconocidas o vacías y colapsa separadores', () => {
    expect(
      renderTemplate('%%cuisine%% %%sep%% %%title%% %%sep%% %%sep%% %%sitename%%', vars, '·'),
    ).toBe('Sayulita · ChefConnectMX');
    expect(renderTemplate('%%nope%% %%title%%', vars, '·')).toBe('Sayulita');
  });

  it('limpia comas y espacios que dejan las variables vacías', () => {
    expect(
      renderTemplate(
        '%%ally_name%%, %%ally_type%% privado en %%zone%% %%sep%% %%sitename%%',
        vars,
        '·',
      ),
    ).toBe('Mariana Ortega, chef privado en Sayulita · ChefConnectMX');
    expect(renderTemplate('%%cuisine%%, %%ally_name%% .', vars, '·')).toBe('Mariana Ortega.');
    expect(renderTemplate('Hola  ,  mundo..', {}, '·')).toBe('Hola, mundo.');
  });

  it('pone la primera letra en mayúscula', () => {
    expect(renderTemplate('%%ally_type%% privado', vars, '·')).toBe('Chef privado');
  });

  it('las variables no distinguen mayúsculas', () => {
    expect(renderTemplate('%%ZONE%%', vars, '·')).toBe('Sayulita');
  });

  it('sin separador configurado usa «·»', () => {
    expect(renderTemplate('A %%sep%% B', {}, ' ')).toBe('A · B');
  });

  it('detecta si un texto usa variables', () => {
    expect(hasVariables('Hola %%title%%')).toBe(true);
    expect(hasVariables('Hola 100%')).toBe(false);
  });
});
