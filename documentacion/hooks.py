"""El tema escribe lang="pt_BR"; en HTML el código correcto es pt-BR."""


def on_post_page(output, page, config):
    return output.replace('<html lang="pt_BR"', '<html lang="pt-BR"', 1)
