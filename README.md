<p align="center">
  <a href="https://capibr.github.io/bibliotecas/certidao"><img src="https://raw.githubusercontent.com/capibr/.github/main/assets/brand/logo.svg" width="96" alt="Capi, a capivara da Capibr"></a>
</p>

<h1 align="center">capibr/certidao</h1>

<p align="center">
  <strong>Validação e geração da matrícula das certidões de nascimento, casamento e óbito para PHP.</strong><br>
  Offline, sem dependências de terceiros e com a mesma API em TypeScript, Python e Java.
</p>

<p align="center">
  <a href="https://packagist.org/packages/capibr/certidao"><img src="https://img.shields.io/packagist/v/capibr/certidao?style=flat-square&color=1F9D55&label=packagist" alt="Versão no Packagist"></a>
  <a href="https://github.com/capibr/br/actions/workflows/ci.yml"><img src="https://img.shields.io/github/actions/workflow/status/capibr/br/ci.yml?branch=main&style=flat-square&label=CI" alt="CI"></a>
  <a href="https://github.com/capibr/br/actions/workflows/ci.yml"><img src="https://img.shields.io/badge/cobertura-100%25-1F9D55?style=flat-square" alt="Cobertura 100%"></a>
  <a href="https://www.php.net"><img src="https://img.shields.io/packagist/dependency-v/capibr/certidao/php?style=flat-square&color=15402A&label=php" alt="PHP"></a>
  <a href="https://github.com/capibr/br/blob/main/packages/php/certidao/LICENSE"><img src="https://img.shields.io/badge/licen%C3%A7a-MIT-0E2A1B?style=flat-square" alt="Licença MIT"></a>
</p>

<p align="center">
  <a href="https://capibr.github.io/bibliotecas/certidao"><b>Documentação</b></a> ·
  <a href="https://capibr.github.io/ferramentas/#certidao">Testar no navegador</a> ·
  <a href="https://github.com/capibr/br/tree/main/packages/js/certidao">TypeScript</a> ·
  <a href="https://github.com/capibr/br/tree/main/packages/python/certidao">Python</a> ·
  <a href="https://github.com/capibr/br/tree/main/packages/java/certidao">Java</a>
</p>

<br>

A matrícula é o número nacional de 32 dígitos que o CNJ adotou no Provimento 63/2017 (hoje
consolidado no Provimento 149/2023). Confere o tamanho e os dois dígitos verificadores, e informa o
tipo de certidão pelo dígito do tipo de livro. Não consulta a CRC Nacional, então não diz se o
registro existe.

## Instalação

```sh
composer require capibr/certidao
```

PHP 8.3 ou mais recente. Sem dependências além de
[`capibr/core`](https://github.com/capibr/br/tree/main/packages/php/core).

## Uso

Atalhos estáticos, os mesmos helpers do pacote TypeScript com o sufixo `Value`:

```php
use Capibr\Certidao\Certidao;

Certidao::isValidValue('001883 01 55 1987 1 00018 050 0000566 65'); // true
Certidao::isValidValue('00188301551987100018050000056600');         // false
Certidao::stripValue('001883 01 55 1987 1 00018 050 0000566 65');   // '00188301551987100018050000056665'
Certidao::formatValue('001883 01 55 1987 1 00018 050 0000566 65');  // '00188301551987100018050000056665'
Certidao::generate();                                               // uma matrícula válida, para dados de teste

$result = Certidao::validateValue('00188301551987100018050000056600');
$result->valid;          // false
$result->reason?->value; // 'bad_check_digit'

Certidao::validateValue('00188301551987100018050000056665')->meta?->type; // 'birth'
```

Com o objeto você tem listas de permissão e de bloqueio e a versão que lança exceção:

```php
use Capibr\Certidao\Certidao;
use Capibr\Core\Exceptions\ValidationException;

(new Certidao('00188301551987100018050000056665'))
    ->denyList(['001883 01 55 1987 1 00018 050 0000566 65'])
    ->validate()->reason; // ReasonCode::Denied

try {
    (new Certidao('123'))->validateOrFail();
} catch (ValidationException $e) {
    $e->reason; // ReasonCode::WrongLength
}
```

As listas comparam só os dígitos. A lista de permissão vence tudo, inclusive o dígito
verificador, e um valor aceito por ela não traz `meta`.

## API

| PHP                           | TypeScript        | O que faz                                                                          |
| ----------------------------- | ----------------- | ---------------------------------------------------------------------------------- |
| `Certidao::isValidValue($v)`  | `isValid(v)`      | `true` quando é uma matrícula válida, com ou sem separadores                       |
| `Certidao::validateValue($v)` | `validate(v)`     | `ValidationResult` com `valid`, `reason`, `normalized` e `meta`                    |
| `Certidao::formatValue($v)`   | `format(v)`       | Só os dígitos (a matrícula não tem máscara)                                        |
| `Certidao::stripValue($v)`    | `strip(v)`        | Tira tudo o que não é dígito                                                       |
| `Certidao::generate()`        | `generate()`      | Uma matrícula válida e aleatória, para dados de teste                              |
| `new Certidao($v)`            | `new Certidao(v)` | Mesmo comportamento, com `allowList()`, `denyList()`, `validateOrFail()` e `raw()` |

## A matrícula

São 32 dígitos, nesta ordem:

| Posições | Campo                                          |
| -------- | ---------------------------------------------- |
| 1 a 6    | Código Nacional da Serventia (CNS) do cartório |
| 7 e 8    | Código do acervo (`01` para o acervo próprio)  |
| 9 e 10   | Tipo de serviço (`55` para o registro civil)   |
| 11 a 14  | Ano do registro                                |
| 15       | Tipo de livro                                  |
| 16 a 20  | Número do livro                                |
| 21 a 23  | Número da folha                                |
| 24 a 30  | Número do termo                                |
| 31 e 32  | Dígitos verificadores                          |

Cada dígito verificador é a soma dos dígitos anteriores com pesos decrescentes (de 31 a 2 para o
primeiro, de 32 a 2 para o segundo), multiplicada por 10, módulo 11; um resto 10 vira 1. A
certidão impressa costuma separar os campos com espaços, mas o pacote não aplica máscara:
`formatValue()` devolve só os dígitos, igual a `stripValue()`.

`meta->type` traz o tipo de certidão pelo dígito do tipo de livro:

| Dígito | Livro              | `meta->type` |
| ------ | ------------------ | ------------ |
| 1      | A                  | `birth`      |
| 2      | B                  | `marriage`   |
| 3      | B Auxiliar         | `marriage`   |
| 4      | C                  | `death`      |
| 5      | C Auxiliar         | `stillbirth` |
| 7      | E                  | `other`      |
| outro  | (não identificado) | `null`       |

### Motivos de rejeição

Os valores de `Capibr\Core\Contracts\ReasonCode`, na ordem em que são verificados (as listas vêm
antes do cálculo):

| `reason`          | Quando                                        |
| ----------------- | --------------------------------------------- |
| `denied`          | O valor está na lista de bloqueio             |
| `wrong_length`    | Não sobram 32 dígitos depois de tirar o resto |
| `bad_check_digit` | Os dígitos verificadores não batem            |

Não existe sequência reservada: `00000000000000000000000000000000` passa, porque os dígitos
verificadores de uma base de zeros são zero.

`generate()` serve para dados de teste: um código de cartório aleatório, acervo `01`, serviço `55`,
um ano de 1976 até o ano corrente (pelo relógio, em UTC), um dos tipos de livro da tabela, livro,
folha e termo aleatórios e os dois dígitos verificadores. A matrícula passa na validação, mas não
aponta para um registro real.

## Licença

[MIT](https://github.com/capibr/br/blob/main/packages/php/certidao/LICENSE) · Parte da
[Capibr](https://github.com/capibr), ferramentas abertas para o que só existe no Brasil.
