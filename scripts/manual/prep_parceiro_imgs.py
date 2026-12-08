#!/usr/bin/env python3
"""Prepara as imagens do Manual da Parceira: recorta e reduz os prints brutos (pasta SRC) para docs/manual/img/parceiro-*.png.
Uso: SRC=<pasta dos prints> python3 prep_parceiro_imgs.py"""
import os, sys
from PIL import Image
SRC = os.environ.get('SRC', 'shots/pg'); DST = '/home/will/code/SICODE2/docs/manual/img'
# nome final: (arquivo de origem, recorte opcional (x0,y0,x1,y1))
M = {
 'menu': ('ptx01_menu', None),
 'dash-01-topo': ('ptc01_main', (0, 0, 2200, 1100)),
 'dash-02-resumo': ('ptc01_main', (330, 1178, 2200, 1684)),
 'dash-03-tempo': ('ptc01_main', (330, 1690, 2200, 2530)),
 'dash-04-prazos': ('ptc01_main', (330, 2540, 2200, 3340)),
 'busca-01': ('ptc02_busca', None), 'busca-02-ficha': ('ptx12_ficha', None),
 'viab-01-lista': ('ptc03_todo', None), 'viab-02-detalhes': ('ptx02_viab_detalhes', (520, 15, 1670, 720)), 'viab-03-entrega': ('ptm02_viab_entrega', None),
 'viab-04-entrega-sim': ('ptm03_viab_entrega_sim', None), 'viab-05-tratativa': ('ptc04_tratativa', None), 'viab-06-responder': ('ptm04_tratativa_responder', None),
 'viab-07-tacitas': ('ptc05_tacitas', None), 'viab-08-historico': ('ptc06_hist_viab', None),
 'conc-01-busca': ('ptc07_inf_busca', None), 'conc-02-resultado': ('ptx06_wr_resultado', (480, 0, 1360, 400)), 'conc-03-confirma': ('ptx03_wr_confirma', None),
 'conc-04-bloqueada': ('ptx05_wr_bloqueada', None),
 'conc-05-form-a': ('ptx04_wr_form', (330, 150, 2170, 1130)), 'conc-06-form-b': ('ptx04_wr_form', (330, 1085, 2170, 1930)), 'conc-07-form-c': ('ptx04_wr_form', (330, 1935, 2170, 3310)),
 'conc-08-rejeitados': ('ptc08_rejeitados', None), 'conc-09-rejeicao': ('ptm05_rejeitado_detalhes', None), 'conc-10-concluidas': ('ptc10_concluidas', None),
 'conc-11-detalhe': ('ptm06_concluida_detalhes', None), 'conc-12-ads-busca': ('ptx07b_ads_livre', None), 'conc-12b-ads-bloqueada': ('ptx07_ads_busca', (440, 0, 1400, 740)),
 'conc-13-ads-form': ('ptx09_ads_form', (330, 150, 2170, None)), 'conc-14-solicitacoes': ('ptx13_ads_solicit', None), 'conc-15-equipamentos': ('ptc11_equip', None),
 'parc-01-busca': ('ptx10_parcial_busca', (440, 0, 1400, 740)), 'parc-02-form': ('ptx11_parcial_form', (780, 150, 1720, 1000)), 'parc-03-lista': ('ptc13_parciais', None), 'parc-04-detalhe': ('ptm07_parcial_detalhes', None),
 'recl-01-lista': ('ptc14_reclamacoes', None), 'recl-02-historico': ('ptc15_recl_hist', None),
 'd5-01-lista': ('ptc16_d5', None), 'd5-02-concluir': ('ptm08_d5_concluir', None), 'd5-03-rejeitadas': ('ptc17_d5_rej', None), 'd5-04-historico': ('ptc18_d5_hist', None), 'd5-05-ver': ('ptm09_d5_ver', None),
 'enc-01-lista': ('ptc19_enc', None), 'enc-02-pendencia': ('ptm10_enc_pedido', (330, 60, 2170, None)), 'enc-03-obra': ('ptm11_enc_obra', (330, 60, 2170, None)), 'enc-04-historico': ('ptc20_enc_hist', None),
 'adm-01-lista': ('pta01_users', None), 'adm-02-novo': ('pta02_novo', None), 'adm-03-editar': ('pta03_editar', None), 'adm-04-massa': ('pta04_massa', None),
 'adm-05-importar': ('pta05_importar', None), 'adm-06-sem-acesso': ('pta06_sem_acesso', None), 'adm-07-auditoria': ('pta07_auditoria', None),
}
feitas, faltam = 0, []
for dst, (src, box) in M.items():
    p = f'{SRC}/{src}.png'
    if not os.path.exists(p): faltam.append(dst); continue
    im = Image.open(p).convert('RGB')
    if box:
        x0, y0, x1, y1 = box; im = im.crop((x0, y0, min(x1, im.size[0]), min(y1 or im.size[1], im.size[1])))
    if dst == 'menu':  # o menu é muito alto: divide em 3 colunas lado a lado para caber numa página
        w, h = im.size; k = -(-h // 3); cols = [im.crop((0, i * k, w, min(h, (i + 1) * k))) for i in range(3)]
        out = Image.new('RGB', (w * 3 + 40, k), 'white')
        for i, c in enumerate(cols): out.paste(c, (i * (w + 20), 0))
        im = out
    if im.size[0] > 1800: im = im.resize((1800, round(im.size[1] * 1800 / im.size[0])), Image.LANCZOS)
    im.save(f'{DST}/parceiro-{dst}.png', optimize=True); feitas += 1
print('geradas', feitas, '| sem origem:', ', '.join(faltam) or '-')
