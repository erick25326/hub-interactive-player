// QUÉ ETIQUETAS Y NOTAS ABRE CADA ALUMNO (1.6.0): el reproductor avisa a toque.php una vez
// por apertura: tocar el pin de una etiqueta (no pasar el mouse por encima), expandir un
// término del glosario de la TV, o una nota que se muestra. toques=1 hace que la página de
// mentira mande toqueUrl en MOODLE_CONTEXT, como player.php; /toque anota cada pedido en
// srv.fin.toques. Lo del servidor (validar la interacción, sumar `veces`, la consulta) lo
// prueba correr.php. Interacciones (?ias=glosario): la etiqueta data-link (2 a 8 s, arriba
// a la izquierda) y la nota nota7 (7 s), entre otras.
import { describe } from 'node:test';
import assert from 'node:assert/strict';
import { paso } from '../apoyo/entorno.mjs';
import { dormir } from '../apoyo/chrome.mjs';

const PIN = '.iv-label-pin .iv-label-btn';
const Q = { motor: 'hls', ias: 'glosario', toques: '1' };

export function registrar(entorno) {
  const p = entorno.pagina;
  const srv = entorno.srv;
  const de = (n0, id) => srv.fin.toques.slice(n0).filter((t) => t.interactionid === id);
  async function esperarToques(n0, id, cuantos, tope = 4000) {
    const hasta = Date.now() + tope;
    while (Date.now() < hasta) {
      if (de(n0, id).length >= cuantos) break;
      await dormir(100);
    }
    // Un rato más: que no llegue uno de más.
    await dormir(600);
    return de(n0, id);
  }
  const pinVisible = () => p.debe(`[...D.querySelectorAll(${JSON.stringify(PIN)})].some((b) => b.textContent === 'Data Link')`, 8000, 'no apareció el pin de Data Link');

  describe('qué etiquetas y notas abre el alumno (1.6.0)', () => {
    paso(entorno, 'escritorio: pasar el mouse no cuenta; cada clic que abre la etiqueta manda un toque, cerrarla no; la nota cuenta al aparecer', async () => {
      const n0 = srv.fin.toques.length;
      await p.abrir({ query: Q });
      await p.reproducir();
      await pinVisible();
      // Sólo el mouse por encima del pin.
      const c = await p.apuntar(PIN);
      await p.cdp.cmd('Input.dispatchMouseEvent', { type: 'mouseMoved', x: c.x, y: c.y });
      await dormir(800);
      assert.equal(de(n0, 'data-link').length, 0, 'pasar el mouse por encima no es abrirla');
      await p.clic(PIN);
      await p.debe(`!!D.querySelector('.iv-label-popup')`, 3000, 'no se abrió la definición');
      let t = await esperarToques(n0, 'data-link', 1);
      assert.equal(t.length, 1, `abrirla: un toque (${JSON.stringify(t)})`);
      assert.deepEqual([t[0].cmid, typeof t[0].sesskey], ['7', 'string'], 'con el cmid y el sesskey, como answer.php');
      await p.clic(PIN);
      await p.debe(`!D.querySelector('.iv-label-popup')`, 3000, 'no se cerró la definición');
      t = await esperarToques(n0, 'data-link', 2, 1000);
      assert.equal(t.length, 1, 'cerrarla no cuenta');
      // Abrirla otra vez es otra apertura.
      await p.clic(PIN);
      t = await esperarToques(n0, 'data-link', 2);
      assert.equal(t.length, 2, 'volver a abrirla: otro toque');
      await p.clic(PIN);
      // La nota de los 7 s frena y aparece sola: cuenta una vez.
      await p.debe(`A.tarjeta()?.id === 'nota7'`, 12000, 'no frenó en la nota de los 7');
      const n = await esperarToques(n0, 'nota7', 1);
      assert.equal(n.length, 1, `la nota mostrada: un toque (${JSON.stringify(n)})`);
      await p.responder();
      assert.equal((await esperarToques(n0, 'nota7', 2, 800)).length, 1, 'cerrar la nota no cuenta');
    }, { timeout: 60000 });

    paso(entorno, 'pantalla completa: el toque sale igual', async () => {
      const n0 = srv.fin.toques.length;
      await p.abrir({ pagina: 'marco.html', query: Q });
      await p.clic('.iv-fs-btn');
      await p.debe(`A.estado().botonFS === 'Salir de pantalla completa'`, 5000, 'no entró en pantalla completa');
      await p.reproducir();
      await pinVisible();
      await p.clic(PIN);
      assert.equal((await esperarToques(n0, 'data-link', 1)).length, 1, 'en pantalla completa: un toque');
      await p.clic('.iv-fs-btn');
    }, { timeout: 60000 });

    paso(entorno, 'celular (375×740, táctil): tocar el pin manda un toque', async () => {
      try {
        await p.vista({ ancho: 375, alto: 740, movil: true, escala: 2, tactil: true });
        const n0 = srv.fin.toques.length;
        await p.abrir({ pagina: 'marco.html', query: { ...Q, ancho: '375px' } });
        await p.reproducir();
        await pinVisible();
        await p.toque(PIN);
        await p.debe(`!!D.querySelector('.iv-label-popup')`, 3000, 'el toque no abrió la definición');
        assert.equal((await esperarToques(n0, 'data-link', 1)).length, 1, 'en el celular: un toque');
      } finally {
        await p.vista();
      }
    }, { timeout: 60000 });

    paso(entorno, 'transmitiendo a la TV: expandir un término del glosario cuenta, plegarlo no', async () => {
      const n0 = srv.fin.toques.length;
      await p.abrir({ pagina: 'marco.html', query: { ...Q, cast: 'fake', lat: '120', ancho: '375px' }, progreso: { completed: ['nota7'], currentTime: 8 }, esperarEn: 8 });
      await p.debe(`A.estado().botonTV === 'Transmitir a la TV'`, 10000, 'no apareció el botón de la TV');
      await p.reproducir();
      await p.clic('.iv-tv-btn');
      const fila = '.iv-gv [data-termino="data-link"] .iv-gv-cab';
      await p.debe(`!!D.querySelector(${JSON.stringify(fila)})`, 10000, 'no apareció el glosario en vivo con Data Link');
      await p.clic(fila);
      assert.equal((await esperarToques(n0, 'data-link', 1)).length, 1, 'expandir: un toque');
      await p.clic(fila);
      assert.equal((await esperarToques(n0, 'data-link', 2, 800)).length, 1, 'plegar no cuenta');
    }, { timeout: 60000 });

    paso(entorno, 'fuera del campus (sin toqueUrl: demo, configurador, SCORM) no se manda nada', async () => {
      const n0 = srv.fin.toques.length;
      await p.abrir({ query: { motor: 'hls', ias: 'glosario' } });
      await p.reproducir();
      await pinVisible();
      await p.clic(PIN);
      await p.debe(`!!D.querySelector('.iv-label-popup')`, 3000, 'no se abrió la definición');
      await dormir(1000);
      assert.equal(srv.fin.toques.length, n0, 'sin toqueUrl, ningún pedido');
    }, { timeout: 60000 });
  });
}
