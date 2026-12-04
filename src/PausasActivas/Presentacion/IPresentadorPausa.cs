using PausasActivas.Nucleo;

namespace PausasActivas.Presentacion;

internal interface IPresentadorPausa
{
    event EventHandler? PosponerSolicitado;
    event EventHandler? SaltarSolicitado;
    event EventHandler? TermineSolicitado;

    void Mostrar(Image imagen, int posposicionesRestantes, int duracionSegundos = ConstantesPausa.DuracionSegundos);
    void MostrarSecuencia(IReadOnlyList<Image> imagenes, int posposicionesRestantes, int duracionSegundos = ConstantesPausa.DuracionSegundos, int segundosPorImagen = 60);
    void Cerrar();
}
