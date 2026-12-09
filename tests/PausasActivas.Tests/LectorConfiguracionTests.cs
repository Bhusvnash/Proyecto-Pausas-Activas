using PausasActivas.Nucleo;

namespace PausasActivas.Tests;

public class LectorConfiguracionTests
{
    [Fact]
    public void Lee_json_valido_en_snake_case_desde_la_api()
    {
        var json = """
            {
              "version": 4,
              "horas_pausa": ["08:00", "11:30", "15:00"],
              "dias_laborables": ["Monday", "Wednesday", "Friday"],
              "duracion_segundos": 300,
              "posponer_minutos": 10,
              "max_posposiciones": 2,
              "max_saltos_dia": 1
            }
            """;

        var resultado = LectorConfiguracion.LeerDesdeJson(json);

        Assert.Null(resultado.Error);
        Assert.NotNull(resultado.Configuracion);
        Assert.Equal(4, resultado.Configuracion!.Version);
        Assert.Equal([new TimeOnly(8, 0), new TimeOnly(11, 30), new TimeOnly(15, 0)], resultado.Configuracion.HorasPausa);
        Assert.Equal([DayOfWeek.Monday, DayOfWeek.Wednesday, DayOfWeek.Friday], resultado.Configuracion.DiasLaborables);
        Assert.Equal(300, resultado.Configuracion.DuracionSegundos);
        Assert.Equal(10, resultado.Configuracion.PosponerMinutos);
        Assert.Equal(2, resultado.Configuracion.MaxPosposiciones);
        Assert.Equal(1, resultado.Configuracion.MaxSaltosDia);
    }

    [Fact]
    public void Lee_json_valido_en_camel_case_y_elimina_duplicados()
    {
        var json = """
            {
              "version": 2,
              "horasPausa": ["10:00", "10:00", "14:00"],
              "diasLaborables": ["Monday", "monday", "Tuesday"],
              "duracionSegundos": 45,
              "posponerMinutos": 5,
              "maxPosposiciones": 0,
              "maxSaltosDia": 0
            }
            """;

        var resultado = LectorConfiguracion.LeerDesdeJson(json);

        Assert.Null(resultado.Error);
        Assert.NotNull(resultado.Configuracion);
        Assert.Equal([new TimeOnly(10, 0), new TimeOnly(14, 0)], resultado.Configuracion!.HorasPausa);
        Assert.Equal([DayOfWeek.Monday, DayOfWeek.Tuesday], resultado.Configuracion.DiasLaborables);
        Assert.Equal(0, resultado.Configuracion.MaxPosposiciones);
        Assert.Equal(0, resultado.Configuracion.MaxSaltosDia);
    }

    [Fact]
    public void Sin_max_saltos_dia_falla_y_no_usa_valores_por_defecto()
    {
        var json = """
            {
              "version": 1,
              "horas_pausa": ["09:00"],
              "dias_laborables": ["Monday"],
              "duracion_segundos": 300,
              "posponer_minutos": 10,
              "max_posposiciones": 2
            }
            """;

        var resultado = LectorConfiguracion.LeerDesdeJson(json);

        Assert.Null(resultado.Configuracion);
        Assert.NotNull(resultado.Error);
        Assert.Contains("max_saltos_dia", resultado.Error, StringComparison.Ordinal);
    }

    [Theory]
    [InlineData("")]
    [InlineData("{ json roto")]
    [InlineData("[\"no\", \"objeto\"]")]
    public void Json_vacio_o_invalido_retorna_null_sin_lanzar(string entrada)
    {
        var resultado = LectorConfiguracion.LeerDesdeJson(entrada);

        Assert.Null(resultado.Configuracion);
        Assert.NotNull(resultado.Error);
    }

    [Fact]
    public void Hora_o_dia_o_duracion_invalidos_retornan_null_con_causa()
    {
        var horaInvalida = LectorConfiguracion.LeerDesdeJson("""
            {
              "version": 1,
              "horas_pausa": ["25:99"],
              "dias_laborables": ["Monday"],
              "duracion_segundos": 300,
              "posponer_minutos": 10,
              "max_posposiciones": 2,
              "max_saltos_dia": 1
            }
            """);
        Assert.Null(horaInvalida.Configuracion);
        Assert.Contains("25:99", horaInvalida.Error, StringComparison.Ordinal);

        var duracionFueraRango = LectorConfiguracion.LeerDesdeJson("""
            {
              "version": 1,
              "horas_pausa": ["09:00"],
              "dias_laborables": ["Monday"],
              "duracion_segundos": 2,
              "posponer_minutos": 10,
              "max_posposiciones": 2,
              "max_saltos_dia": 1
            }
            """);
        Assert.Null(duracionFueraRango.Configuracion);
        Assert.Contains("duracion_segundos", duracionFueraRango.Error, StringComparison.Ordinal);
    }
}
